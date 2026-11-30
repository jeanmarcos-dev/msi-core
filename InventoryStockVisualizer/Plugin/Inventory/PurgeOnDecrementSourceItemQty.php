<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Plugin\Inventory;

use Magento\Inventory\Model\ResourceModel\SourceItem\DecrementQtyForMultipleSourceItem;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryStockVisualizer\Model\Cache\DispatchPurge;
use Magento\InventoryStockVisualizer\Model\Cache\GetEnabledStoreIds;
use Psr\Log\LoggerInterface;

/**
 * Purge visualizer fragments after direct resource-level source item decrements.
 */
class PurgeOnDecrementSourceItemQty
{
    /**
     * @param GetEnabledStoreIds $getEnabledStoreIds
     * @param DispatchPurge $dispatchPurge
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly GetEnabledStoreIds $getEnabledStoreIds,
        private readonly DispatchPurge $dispatchPurge,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Purge decremented SKUs after the direct SQL update completes.
     *
     * @param DecrementQtyForMultipleSourceItem $subject
     * @param mixed $result
     * @param array $decrementItems
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(DecrementQtyForMultipleSourceItem $subject, $result, array $decrementItems)
    {
        if (empty($decrementItems)) {
            return $result;
        }

        try {
            if ($this->getEnabledStoreIds->execute() !== []) {
                $skus = [];
                foreach ($decrementItems as $item) {
                    $sourceItem = $item['source_item'] ?? null;
                    if ($sourceItem instanceof SourceItemInterface) {
                        $skus[] = (string) $sourceItem->getSku();
                    }
                }
                if ($skus) {
                    $this->dispatchPurge->execute($skus);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                'Stock visualizer cache purge failed: ' . $e->getMessage(),
                ['exception' => $e]
            );
        }

        return $result;
    }
}
