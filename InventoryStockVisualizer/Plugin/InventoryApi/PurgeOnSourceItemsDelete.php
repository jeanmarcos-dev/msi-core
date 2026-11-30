<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Plugin\InventoryApi;

use Magento\InventoryApi\Api\SourceItemsDeleteInterface;
use Magento\InventoryStockVisualizer\Model\Cache\DispatchPurge;
use Magento\InventoryStockVisualizer\Model\Cache\GetEnabledStoreIds;
use Magento\InventoryStockVisualizer\Model\Cache\ResolveSkusToPurge;
use Magento\InventoryStockVisualizer\Model\Cache\SnapshotSourceItemQty;
use Magento\InventoryStockVisualizer\Model\Cache\SourceItemDeltaBuilder;
use Psr\Log\LoggerInterface;

/**
 * Purge the visualizer fragment for every SKU whose source assignment was removed.
 */
class PurgeOnSourceItemsDelete
{
    /**
     * @param GetEnabledStoreIds $getEnabledStoreIds
     * @param SnapshotSourceItemQty $snapshotSourceItemQty
     * @param SourceItemDeltaBuilder $sourceItemDeltaBuilder
     * @param ResolveSkusToPurge $resolveSkusToPurge
     * @param DispatchPurge $dispatchPurge
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly GetEnabledStoreIds $getEnabledStoreIds,
        private readonly SnapshotSourceItemQty $snapshotSourceItemQty,
        private readonly SourceItemDeltaBuilder $sourceItemDeltaBuilder,
        private readonly ResolveSkusToPurge $resolveSkusToPurge,
        private readonly DispatchPurge $dispatchPurge,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Snapshot before deleting and purge affected fragments after the delete succeeds.
     *
     * @param SourceItemsDeleteInterface $subject
     * @param callable $proceed
     * @param \Magento\InventoryApi\Api\Data\SourceItemInterface[] $sourceItems
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(SourceItemsDeleteInterface $subject, callable $proceed, array $sourceItems)
    {
        $enabled = false;
        $snapshot = [];
        try {
            $enabled = $this->getEnabledStoreIds->execute() !== [];
            if ($enabled) {
                $snapshot = $this->snapshotSourceItemQty->execute($sourceItems);
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                'Stock visualizer cache purge failed: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        $result = $proceed($sourceItems);

        if ($enabled) {
            try {
                $deltas = $this->sourceItemDeltaBuilder->build($sourceItems, $snapshot, true);
                if ($deltas) {
                    $this->dispatchPurge->execute($this->resolveSkusToPurge->execute($deltas));
                }
            } catch (\Throwable $e) {
                $this->logger->error(
                    'Stock visualizer cache purge failed: ' . $e->getMessage(),
                    ['exception' => $e]
                );
            }
        }

        return $result;
    }
}
