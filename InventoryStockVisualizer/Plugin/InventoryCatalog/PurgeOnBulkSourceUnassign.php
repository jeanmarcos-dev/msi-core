<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Plugin\InventoryCatalog;

use Magento\InventoryCatalog\Model\ResourceModel\BulkSourceUnassign;
use Magento\InventoryStockVisualizer\Model\Cache\DispatchPurge;
use Magento\InventoryStockVisualizer\Model\Cache\GetEnabledStoreIds;
use Psr\Log\LoggerInterface;

/**
 * Purge visualizer fragments after a bulk source unassign removes source items directly.
 */
class PurgeOnBulkSourceUnassign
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
     * Purge affected SKUs when the unassign deleted at least one source item.
     *
     * @param BulkSourceUnassign $subject
     * @param int $result
     * @param string[] $skus
     * @return int
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(BulkSourceUnassign $subject, int $result, array $skus): int
    {
        if ($result <= 0 || empty($skus)) {
            return $result;
        }

        try {
            if ($this->getEnabledStoreIds->execute() !== []) {
                $this->dispatchPurge->execute($skus);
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
