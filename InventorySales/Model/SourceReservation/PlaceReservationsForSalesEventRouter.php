<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Model\SourceReservation;

use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;
use Magento\InventorySales\Model\PlaceReservationsForSalesEvent;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetPendingSourceReservations;
use Magento\InventorySales\Model\SalesEventToArrayConverter;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterface;
use Magento\InventorySalesApi\Api\GetStockBySalesChannelInterface;
use Magento\InventorySalesApi\Api\PlaceReservationsForSalesEventInterface;

/**
 * Route reservation placement to the legacy or the source-aware implementation based on the feature flag.
 */
class PlaceReservationsForSalesEventRouter implements PlaceReservationsForSalesEventInterface
{
    private const FLOAT_EPSILON = 0.000001;

    /**
     * @param PlaceReservationsForSalesEvent $legacyPlaceReservations
     * @param PlaceSourceAwareReservationsForSalesEvent $sourceAwarePlaceReservations
     * @param SourceReservationsConfig $sourceReservationsConfig
     * @param GetStockBySalesChannelInterface $getStockBySalesChannel
     * @param GetPendingSourceReservations $getPendingSourceReservations
     * @param SalesEventToArrayConverter $salesEventToArrayConverter
     */
    public function __construct(
        private readonly PlaceReservationsForSalesEvent $legacyPlaceReservations,
        private readonly PlaceSourceAwareReservationsForSalesEvent $sourceAwarePlaceReservations,
        private readonly SourceReservationsConfig $sourceReservationsConfig,
        private readonly GetStockBySalesChannelInterface $getStockBySalesChannel,
        private readonly GetPendingSourceReservations $getPendingSourceReservations,
        private readonly SalesEventToArrayConverter $salesEventToArrayConverter
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $items, SalesChannelInterface $salesChannel, SalesEventInterface $salesEvent): void
    {
        if ($this->sourceReservationsConfig->isEnabled()
            || $this->hasOpenSourceReservationsToCompensate($items, $salesChannel, $salesEvent)
        ) {
            $this->sourceAwarePlaceReservations->execute($items, $salesChannel, $salesEvent);
        } else {
            $this->legacyPlaceReservations->execute($items, $salesChannel, $salesEvent);
        }
    }

    /**
     * Whether a compensation event targets an order with open source-attributed reservations.
     *
     * @param ItemToSellInterface[] $items
     * @param SalesChannelInterface $salesChannel
     * @param SalesEventInterface $salesEvent
     * @return bool
     */
    private function hasOpenSourceReservationsToCompensate(
        array $items,
        SalesChannelInterface $salesChannel,
        SalesEventInterface $salesEvent
    ): bool {
        if (empty($items)) {
            return false;
        }

        $skus = $this->extractCompensationSkus($items);
        if (!$skus) {
            return false;
        }

        $eventData = $this->salesEventToArrayConverter->execute($salesEvent);
        $incrementId = (string)($eventData['object_increment_id'] ?? '');
        if ($incrementId === '') {
            return false;
        }

        $stockId = $this->getStockBySalesChannel->execute($salesChannel)->getStockId();
        $pending = $this->getPendingSourceReservations->execute($incrementId, $skus, $stockId);

        return $this->hasOpenSourceBalance($pending);
    }

    /**
     * Extract distinct SKUs when every item is a positive compensation, or an empty array otherwise.
     *
     * @param ItemToSellInterface[] $items
     * @return string[]
     */
    private function extractCompensationSkus(array $items): array
    {
        $skus = [];
        foreach ($items as $item) {
            if ($item->getQuantity() <= self::FLOAT_EPSILON) {
                return [];
            }
            $skus[$item->getSku()] = true;
        }

        return array_map('strval', array_keys($skus));
    }

    /**
     * Whether any pending reservation group carries a negative balance on a concrete source.
     *
     * @param array $pending
     * @return bool
     */
    private function hasOpenSourceBalance(array $pending): bool
    {
        foreach ($pending as $bySource) {
            foreach ($bySource as $sourceCode => $balance) {
                if ((string)$sourceCode !== '' && (float)$balance < -self::FLOAT_EPSILON) {
                    return true;
                }
            }
        }

        return false;
    }
}
