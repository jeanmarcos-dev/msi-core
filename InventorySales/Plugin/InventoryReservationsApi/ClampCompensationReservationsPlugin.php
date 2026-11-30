<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Plugin\InventoryReservationsApi;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationBuilderInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetOrderReservationBalance;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\OrderBalanceGuard;
use Magento\InventorySales\Model\SourceReservation\ReservationOrderIncrementId;
use Psr\Log\LoggerInterface;

/**
 * Clamp compensation (positive) reservations so the cumulative balance of an
 * order per (sku, source) never becomes positive. A release that exceeds the
 * outstanding negative balance would leave a permanent positive residue (the
 * daily cleanup only deletes zero-sum groups) and inflate salable qty. The
 * excess is dropped and traced. Enforced at the single append chokepoint so it
 * covers every path (shipment, cancel, credit memo, manual compensation), in
 * both stock-scoped and source-aware modes. Rows without a resolvable order
 * increment id pass through unchanged.
 */
class ClampCompensationReservationsPlugin
{
    private const EPSILON = 0.000001;

    /**
     * @param GetOrderReservationBalance $getOrderReservationBalance
     * @param ReservationBuilderInterface $reservationBuilder
     * @param LoggerInterface $logger
     * @param OrderBalanceGuard $orderBalanceGuard
     * @param ResourceConnection $resourceConnection
     * @param ReservationOrderIncrementId $reservationOrderIncrementId
     */
    public function __construct(
        private readonly GetOrderReservationBalance $getOrderReservationBalance,
        private readonly ReservationBuilderInterface $reservationBuilder,
        private readonly LoggerInterface $logger,
        private readonly OrderBalanceGuard $orderBalanceGuard,
        private readonly ResourceConnection $resourceConnection,
        private readonly ReservationOrderIncrementId $reservationOrderIncrementId
    ) {
    }

    /**
     * Clamp positive reservations to the outstanding negative balance before appending.
     *
     * @param AppendReservationsInterface $subject
     * @param callable $proceed
     * @param ReservationInterface[] $reservations
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(AppendReservationsInterface $subject, callable $proceed, array $reservations)
    {
        $groups = $this->orderGroups($reservations);
        if (empty($groups)) {
            return $proceed($reservations);
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();
        try {
            $started = microtime(true);
            $committed = $this->orderBalanceGuard->lock(
                $groups,
                fn (array $group): float => $this->readGroupLedger($group)
            );
            $waited = microtime(true) - $started;
            $this->assertAllLocked($reservations, $groups, $committed, $waited);

            $consumed = [];
            $transferReleased = [];
            $hasTransferRelease = [];
            $result = [];
            foreach ($reservations as $reservation) {
                $clamped = $this->clamp(
                    $reservation,
                    $committed,
                    $consumed,
                    $transferReleased,
                    $hasTransferRelease
                );
                if ($clamped !== null) {
                    $result[] = $clamped;
                }
            }

            if (!empty($result)) {
                $proceed($result);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Collect the distinct order groups of a batch that carries a release, keyed by their balance key.
     *
     * @param ReservationInterface[] $reservations
     * @return array
     */
    private function orderGroups(array $reservations): array
    {
        $groups = [];
        $releases = false;
        foreach ($reservations as $reservation) {
            $incrementId = $this->reservationOrderIncrementId->execute($reservation);
            if ($incrementId === null) {
                continue;
            }
            $releases = $releases || $reservation->getQuantity() > 0;
            $groups[$this->balanceKey($incrementId, $reservation)] ??= [
                'object_increment_id' => $incrementId,
                'stock_id' => (int)$reservation->getStockId(),
                'sku' => $reservation->getSku(),
                'source_code' => (string)$reservation->getSourceCode(),
            ];
        }

        return $releases ? $groups : [];
    }

    /**
     * Read the reservation ledger balance of a single unseeded group.
     *
     * @param array $group
     * @return float
     */
    private function readGroupLedger(array $group): float
    {
        $ledger = $this->getOrderReservationBalance->execute(
            $group['object_increment_id'],
            [$group['sku']],
            $group['stock_id']
        );

        return $this->sumLedgerBalance($ledger, (string)$group['sku'], (string)$group['source_code']);
    }

    /**
     * Sum ledger entries matching the target SKU and source code case-insensitively.
     *
     * @param array $ledger
     * @param string $targetSku
     * @param string $targetSource
     * @return float
     */
    private function sumLedgerBalance(array $ledger, string $targetSku, string $targetSource): float
    {
        $normalizedSku = mb_strtolower($targetSku, 'UTF-8');
        $normalizedSource = mb_strtolower($targetSource, 'UTF-8');
        $balance = 0.0;
        foreach ($ledger as $sku => $bySource) {
            if (mb_strtolower((string)$sku, 'UTF-8') !== $normalizedSku) {
                continue;
            }
            foreach ($bySource as $sourceCode => $quantity) {
                if (mb_strtolower((string)$sourceCode, 'UTF-8') === $normalizedSource) {
                    $balance += (float)$quantity;
                }
            }
        }

        return $balance;
    }

    /**
     * Return the reservation as-is, clamped, or null when it must be dropped.
     *
     * @param ReservationInterface $reservation
     * @param array $committed
     * @param array $consumed
     * @param array $transferReleased
     * @param array $hasTransferRelease
     * @return ReservationInterface|null
     */
    private function clamp(
        ReservationInterface $reservation,
        array $committed,
        array &$consumed,
        array &$transferReleased,
        array &$hasTransferRelease
    ): ?ReservationInterface {
        $requested = $reservation->getQuantity();
        $incrementId = $this->reservationOrderIncrementId->execute($reservation);
        if ($incrementId === null) {
            return $reservation;
        }
        if ($requested <= 0) {
            return $this->clampTransferPlacement(
                $reservation,
                $incrementId,
                $transferReleased,
                $hasTransferRelease
            );
        }

        $key = $this->balanceKey($incrementId, $reservation);
        $sku = $reservation->getSku();
        $sourceKey = (string)$reservation->getSourceCode();
        $existing = (float)($committed[$key] ?? 0.0);
        $allowed = max(0.0, -$existing) - ($consumed[$key] ?? 0.0);
        $take = min($requested, max(0.0, $allowed));

        if ($take + self::EPSILON < $requested) {
            $this->traceClamp($incrementId, $sku, $sourceKey, $requested, $take);
        }
        if ($this->isSourceTransfer($reservation)) {
            $transferKey = $this->transferKey($incrementId, $reservation);
            $hasTransferRelease[$transferKey] = true;
            $transferReleased[$transferKey] = ($transferReleased[$transferKey] ?? 0.0)
                + ($take > self::EPSILON ? $take : 0.0);
        }
        if ($take <= self::EPSILON) {
            return null;
        }
        $consumed[$key] = ($consumed[$key] ?? 0.0) + $take;

        return $this->rebuildOrKeep($reservation, $take, $requested);
    }

    /**
     * Cap a paired source_transfer destination demand to the quantity actually released at the origin.
     *
     * @param ReservationInterface $reservation
     * @param string $incrementId
     * @param array $transferReleased
     * @param array $hasTransferRelease
     * @return ReservationInterface|null
     */
    private function clampTransferPlacement(
        ReservationInterface $reservation,
        string $incrementId,
        array &$transferReleased,
        array $hasTransferRelease
    ): ?ReservationInterface {
        $requested = $reservation->getQuantity();
        if ($requested >= 0 || !$this->isSourceTransfer($reservation)) {
            return $reservation;
        }
        $transferKey = $this->transferKey($incrementId, $reservation);
        if (!isset($hasTransferRelease[$transferKey])) {
            return $reservation;
        }

        $available = (float)($transferReleased[$transferKey] ?? 0.0);
        $grant = min(-$requested, max(0.0, $available));
        $transferReleased[$transferKey] = max(0.0, $available - $grant);
        if ($grant <= self::EPSILON) {
            return null;
        }

        return $this->rebuildOrKeep($reservation, -$grant, $requested);
    }

    /**
     * Keep the original reservation when the clamped quantity matches, or build a resized copy.
     *
     * @param ReservationInterface $reservation
     * @param float $quantity
     * @param float $requested
     * @return ReservationInterface
     */
    private function rebuildOrKeep(
        ReservationInterface $reservation,
        float $quantity,
        float $requested
    ): ReservationInterface {
        if (abs($quantity - $requested) <= self::EPSILON) {
            return $reservation;
        }

        return $this->reservationBuilder
            ->setSku($reservation->getSku())
            ->setQuantity($quantity)
            ->setStockId($reservation->getStockId())
            ->setMetadata($reservation->getMetadata())
            ->setSourceCode($reservation->getSourceCode())
            ->setObjectIncrementId($reservation->getObjectIncrementId())
            ->build();
    }

    /**
     * Whether a reservation belongs to a MoveSourceReservations transfer batch.
     *
     * @param ReservationInterface $reservation
     * @return bool
     */
    private function isSourceTransfer(ReservationInterface $reservation): bool
    {
        $metadata = $reservation->getMetadata();
        if ($metadata === null || $metadata === '') {
            return false;
        }
        $decoded = json_decode($metadata, true);

        return is_array($decoded) && ($decoded['event_type'] ?? null) === 'source_transfer';
    }

    /**
     * Pairing key linking a source_transfer release to its destination placement.
     *
     * @param string $incrementId
     * @param ReservationInterface $reservation
     * @return string
     */
    private function transferKey(string $incrementId, ReservationInterface $reservation): string
    {
        return json_encode([
            $incrementId,
            (int)$reservation->getStockId(),
            mb_strtolower($reservation->getSku(), 'UTF-8'),
        ]);
    }

    /**
     * Refuse the batch when any group's balance row could not be locked.
     *
     * @param ReservationInterface[] $reservations
     * @param array $groups
     * @param array $committed
     * @param float $waited
     * @return void
     * @throws CouldNotSaveException
     */
    private function assertAllLocked(array $reservations, array $groups, array $committed, float $waited): void
    {
        $locked = array_keys(array_filter($committed, static fn (?float $balance) => $balance === null));
        if (!$locked) {
            return;
        }

        $lockedSet = array_flip($locked);
        foreach ($reservations as $reservation) {
            if ($reservation->getQuantity() <= 0) {
                continue;
            }
            $incrementId = $this->reservationOrderIncrementId->execute($reservation);
            if ($incrementId === null) {
                continue;
            }
            $key = $this->balanceKey($incrementId, $reservation);
            if (isset($lockedSet[$key])) {
                $this->traceUnlocked($incrementId, $reservation, $reservation->getQuantity(), $waited);
            }
        }

        throw new CouldNotSaveException(__(
            'The reservation balance of order %1 stayed locked by another operation. Try again.',
            $groups[$locked[0]]['object_increment_id']
        ));
    }

    /**
     * Balance key of the group a reservation belongs to.
     *
     * @param string $incrementId
     * @param ReservationInterface $reservation
     * @return string
     */
    private function balanceKey(string $incrementId, ReservationInterface $reservation): string
    {
        return json_encode([
            $incrementId,
            (int)$reservation->getStockId(),
            mb_strtolower($reservation->getSku(), 'UTF-8'),
            mb_strtolower((string)$reservation->getSourceCode(), 'UTF-8'),
        ]);
    }

    /**
     * Log a clamped compensation.
     *
     * @param string $incrementId
     * @param string $sku
     * @param string $sourceKey
     * @param float $requested
     * @param float $granted
     * @return void
     */
    private function traceClamp(
        string $incrementId,
        string $sku,
        string $sourceKey,
        float $requested,
        float $granted
    ): void {
        $this->logger->warning(
            'Source-level reservations: clamped compensation exceeding the outstanding balance.',
            [
                'object_increment_id' => $incrementId,
                'sku' => $sku,
                'source_code' => $sourceKey === '' ? null : $sourceKey,
                'requested' => $requested,
                'granted' => $granted,
            ]
        );
    }

    /**
     * Log a compensation left unwritten because its order balance stayed locked.
     *
     * @param string $incrementId
     * @param ReservationInterface $reservation
     * @param float $requested
     * @param float $waited
     * @return void
     */
    private function traceUnlocked(
        string $incrementId,
        ReservationInterface $reservation,
        float $requested,
        float $waited
    ): void {
        $sourceKey = (string)$reservation->getSourceCode();
        $this->logger->error(
            'Source-level reservations: compensation not written, its order balance stayed locked.',
            [
                'object_increment_id' => $incrementId,
                'stock_id' => (int)$reservation->getStockId(),
                'sku' => $reservation->getSku(),
                'source_code' => $sourceKey === '' ? null : $sourceKey,
                'requested' => $requested,
                'waited_seconds' => round($waited, 3),
            ]
        );
    }
}
