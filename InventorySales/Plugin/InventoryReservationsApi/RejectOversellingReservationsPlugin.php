<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Plugin\InventoryReservationsApi;

use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\InventoryApi\Model\CacheInterface;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventorySalesApi\Api\AreProductsSalableForRequestedQtyInterface;
use Magento\InventorySalesApi\Api\Data\IsProductSalableForRequestedQtyRequestInterfaceFactory;

/**
 * Reject demand (negative) reservations that would oversell, enforced at the
 * single append chokepoint so it also covers paths that skip the salability
 * check (direct API, import). Salability is delegated to the place-order chain,
 * so backorders and min-qty are honoured and nothing that Magento already
 * considers sellable is ever rejected.
 */
class RejectOversellingReservationsPlugin
{
    private const EPSILON = 0.000001;

    private const MANUAL_COMPENSATION = 'manual_compensation';

    /**
     * @param AreProductsSalableForRequestedQtyInterface $areProductsSalableForRequestedQty
     * @param IsProductSalableForRequestedQtyRequestInterfaceFactory $requestFactory
     * @param SerializerInterface $serializer
     * @param CacheInterface $cache
     */
    public function __construct(
        private readonly AreProductsSalableForRequestedQtyInterface $areProductsSalableForRequestedQty,
        private readonly IsProductSalableForRequestedQtyRequestInterfaceFactory $requestFactory,
        private readonly SerializerInterface $serializer,
        private readonly CacheInterface $cache
    ) {
    }

    /**
     * Assert every SKU with net demand is still salable for that quantity before appending.
     *
     * @param AppendReservationsInterface $subject
     * @param callable $proceed
     * @param ReservationInterface[] $reservations
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(AppendReservationsInterface $subject, callable $proceed, array $reservations)
    {
        [$netByStock, $skuVariants] = $this->aggregateNetDemand($reservations);

        foreach ($netByStock as $stockId => $netBySku) {
            $demandBySku = [];
            $cacheSkus = [];
            foreach ($netBySku as $skuKey => $net) {
                if ($net < -self::EPSILON) {
                    $variants = $skuVariants[$stockId][$skuKey];
                    $demandBySku[$variants[0]] = -$net;
                    array_push($cacheSkus, ...$variants);
                }
            }
            if ($demandBySku) {
                $this->assertSalable((int)$stockId, $demandBySku, $cacheSkus);
            }
        }

        return $proceed($reservations);
    }

    /**
     * Aggregate net reservation quantities by stock and case-insensitive SKU while tracking raw SKU variants.
     *
     * @param ReservationInterface[] $reservations
     * @return array{0: array<int, array<string, float>>, 1: array<int, array<string, string[]>>}
     */
    private function aggregateNetDemand(array $reservations): array
    {
        $netByStock = [];
        $skuVariants = [];
        foreach ($reservations as $reservation) {
            if ($this->isManualCompensation($reservation)) {
                continue;
            }
            $stockId = (int)$reservation->getStockId();
            $sku = $reservation->getSku();
            $skuKey = mb_strtolower($sku, 'UTF-8');
            if (!isset($skuVariants[$stockId][$skuKey]) || !in_array($sku, $skuVariants[$stockId][$skuKey], true)) {
                $skuVariants[$stockId][$skuKey][] = $sku;
            }
            $netByStock[$stockId][$skuKey] = ($netByStock[$stockId][$skuKey] ?? 0.0) + $reservation->getQuantity();
        }

        return [$netByStock, $skuVariants];
    }

    /**
     * Whether the reservation records a compensation written by inventory:reservation:create-compensations.
     *
     * @param ReservationInterface $reservation
     * @return bool
     */
    private function isManualCompensation(ReservationInterface $reservation): bool
    {
        $metadata = $reservation->getMetadata();
        if ($metadata === null || $metadata === '') {
            return false;
        }
        try {
            $data = $this->serializer->unserialize($metadata);
        } catch (\Throwable $e) {
            return false;
        }

        return is_array($data) && ($data['event_type'] ?? null) === self::MANUAL_COMPENSATION;
    }

    /**
     * Throw when any SKU is not salable for its requested demand on the stock.
     *
     * @param int $stockId
     * @param array<string,float> $demandBySku
     * @param string[] $cacheSkus
     * @return void
     * @throws CouldNotSaveException
     */
    private function assertSalable(int $stockId, array $demandBySku, array $cacheSkus): void
    {
        $this->cache->clean($cacheSkus, $stockId);

        $requests = [];
        foreach ($demandBySku as $sku => $qty) {
            $requests[] = $this->requestFactory->create(['sku' => (string)$sku, 'qty' => $qty]);
        }

        foreach ($this->areProductsSalableForRequestedQty->execute($requests, $stockId) as $result) {
            if (!$result->isSalable()) {
                throw new CouldNotSaveException(
                    __(
                        'Not enough salable quantity to reserve "%sku" in stock %stock.',
                        ['sku' => $result->getSku(), 'stock' => $stockId]
                    )
                );
            }
        }
    }
}
