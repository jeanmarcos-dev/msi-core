<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Plugin\InventoryCatalog;

use Magento\InventoryCatalog\Model\ResourceModel\TransferInventoryPartially;
use Magento\InventoryCatalogApi\Api\Data\PartialInventoryTransferItemInterface;
use Magento\InventoryStockVisualizer\Model\Cache\DispatchPurge;
use Magento\InventoryStockVisualizer\Model\Cache\GetEnabledStoreIds;
use Psr\Log\LoggerInterface;

/**
 * Purge visualizer fragments after a partial inventory transfer updates source quantities directly.
 */
class PurgeOnTransferInventoryPartially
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
     * Purge the transferred SKU after the partial transfer completes.
     *
     * @param TransferInventoryPartially $subject
     * @param mixed $result
     * @param PartialInventoryTransferItemInterface $transfer
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(
        TransferInventoryPartially $subject,
        $result,
        PartialInventoryTransferItemInterface $transfer
    ) {
        try {
            if ($this->getEnabledStoreIds->execute() !== []) {
                $this->dispatchPurge->execute([(string) $transfer->getSku()]);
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
