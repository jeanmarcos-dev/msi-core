<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryShipping\Plugin;

use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\GetSourcesAssignedToStockOrderedByPriorityInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetPendingSourceReservations;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetSourceItemDataBySkusAndSources;
use Magento\InventorySalesApi\Model\StockByWebsiteIdResolverInterface;
use Magento\InventoryShipping\Model\GetManagedItemsToDeductFromShipment;
use Magento\InventoryShipping\Model\ResolveShipmentSourceCode;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;

/**
 * Ship from the source the order reserved its items at, when one enabled source covers reservations and stock.
 */
class PreferAllocatedSourceOnResolveShipmentSourceCodePlugin
{
    private const FLOAT_EPSILON = 0.000001;

    /**
     * @param SourceReservationsConfig $sourceReservationsConfig
     * @param GetManagedItemsToDeductFromShipment $getManagedItemsToDeductFromShipment
     * @param StockByWebsiteIdResolverInterface $stockByWebsiteIdResolver
     * @param GetPendingSourceReservations $getPendingSourceReservations
     * @param GetSourcesAssignedToStockOrderedByPriorityInterface $getSourcesAssignedToStock
     * @param GetSourceItemDataBySkusAndSources $getSourceItemData
     */
    public function __construct(
        private readonly SourceReservationsConfig $sourceReservationsConfig,
        private readonly GetManagedItemsToDeductFromShipment $getManagedItemsToDeductFromShipment,
        private readonly StockByWebsiteIdResolverInterface $stockByWebsiteIdResolver,
        private readonly GetPendingSourceReservations $getPendingSourceReservations,
        private readonly GetSourcesAssignedToStockOrderedByPriorityInterface $getSourcesAssignedToStock,
        private readonly GetSourceItemDataBySkusAndSources $getSourceItemData
    ) {
    }

    /**
     * Return the highest-priority enabled source whose pending reservations and physical stock cover every item.
     *
     * @param ResolveShipmentSourceCode $subject
     * @param callable $proceed
     * @param Shipment $shipment
     * @param Order $order
     * @return string|null
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(
        ResolveShipmentSourceCode $subject,
        callable $proceed,
        Shipment $shipment,
        Order $order
    ): ?string {
        if (!$this->sourceReservationsConfig->isEnabled()) {
            return $proceed($shipment, $order);
        }

        $stockId = (int)$this->stockByWebsiteIdResolver
            ->execute((int)$order->getStore()->getWebsiteId())
            ->getStockId();

        $qtyBySku = [];
        foreach ($this->getManagedItemsToDeductFromShipment->execute($shipment, $stockId) as $itemToDeduct) {
            $qtyBySku[$itemToDeduct->getSku()] = $itemToDeduct->getQty();
        }
        if (!$qtyBySku) {
            return $proceed($shipment, $order);
        }

        $enabledSourceCodes = $this->getEnabledSourceCodes($stockId);
        if (!$enabledSourceCodes) {
            return $proceed($shipment, $order);
        }

        $skus = array_map('strval', array_keys($qtyBySku));
        $pending = $this->getPendingSourceReservations->execute(
            (string)$order->getIncrementId(),
            $skus,
            $stockId
        );
        $sourceItemData = $this->getSourceItemData->execute($skus, $enabledSourceCodes);

        foreach ($enabledSourceCodes as $sourceCode) {
            if ($this->coversEveryItem($sourceCode, $qtyBySku, $pending)
                && $this->hasPhysicalStock($sourceCode, $qtyBySku, $sourceItemData)
            ) {
                return $sourceCode;
            }
        }

        return $proceed($shipment, $order);
    }

    /**
     * Return enabled source codes assigned to the stock, preserving priority order.
     *
     * @param int $stockId
     * @return string[]
     */
    private function getEnabledSourceCodes(int $stockId): array
    {
        $codes = [];
        foreach ($this->getSourcesAssignedToStock->execute($stockId) as $source) {
            if ($source->isEnabled()) {
                $codes[] = (string)$source->getSourceCode();
            }
        }

        return $codes;
    }

    /**
     * Whether the order still reserves at least the shipped quantity of every item at the source.
     *
     * @param string $sourceCode
     * @param array $qtyBySku
     * @param array $pending
     * @return bool
     */
    private function coversEveryItem(string $sourceCode, array $qtyBySku, array $pending): bool
    {
        foreach ($qtyBySku as $sku => $qty) {
            $reserved = -($pending[(string)$sku][$sourceCode] ?? 0.0);
            if ($reserved + self::FLOAT_EPSILON < $qty) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the source currently holds in-stock physical quantity covering every shipped item.
     *
     * @param string $sourceCode
     * @param array $qtyBySku
     * @param array $sourceItemData
     * @return bool
     */
    private function hasPhysicalStock(string $sourceCode, array $qtyBySku, array $sourceItemData): bool
    {
        foreach ($qtyBySku as $sku => $qty) {
            $item = $sourceItemData[$sourceCode][(string)$sku] ?? null;
            if ($item === null) {
                return false;
            }
            $status = (int)($item['status'] ?? SourceItemInterface::STATUS_OUT_OF_STOCK);
            $available = (float)($item['quantity'] ?? 0.0);
            if ($status !== SourceItemInterface::STATUS_IN_STOCK || $available + self::FLOAT_EPSILON < $qty) {
                return false;
            }
        }

        return true;
    }
}
