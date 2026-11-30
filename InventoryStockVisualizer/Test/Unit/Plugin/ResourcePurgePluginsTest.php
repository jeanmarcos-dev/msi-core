<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Test\Unit\Plugin;

use Magento\Inventory\Model\ResourceModel\SourceItem\DecrementQtyForMultipleSourceItem;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryCatalog\Model\ResourceModel\BulkInventoryTransfer;
use Magento\InventoryCatalog\Model\ResourceModel\BulkSourceUnassign;
use Magento\InventoryCatalog\Model\ResourceModel\TransferInventoryPartially;
use Magento\InventoryCatalogApi\Api\Data\PartialInventoryTransferItemInterface;
use Magento\InventoryStockVisualizer\Model\Cache\DispatchPurge;
use Magento\InventoryStockVisualizer\Model\Cache\GetEnabledStoreIds;
use Magento\InventoryStockVisualizer\Plugin\Inventory\PurgeOnDecrementSourceItemQty;
use Magento\InventoryStockVisualizer\Plugin\InventoryCatalog\PurgeOnBulkInventoryTransfer;
use Magento\InventoryStockVisualizer\Plugin\InventoryCatalog\PurgeOnBulkSourceUnassign;
use Magento\InventoryStockVisualizer\Plugin\InventoryCatalog\PurgeOnTransferInventoryPartially;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ResourcePurgePluginsTest extends TestCase
{
    public function testBulkInventoryTransferDispatchesWhenUpdated(): void
    {
        $enabled = $this->createMock(GetEnabledStoreIds::class);
        $enabled->method('execute')->willReturn([1]);
        $dispatch = $this->createMock(DispatchPurge::class);
        $dispatch->expects(self::once())->method('execute')->with(['SKU-1', 'SKU-2']);

        $plugin = new PurgeOnBulkInventoryTransfer($enabled, $dispatch, $this->createMock(LoggerInterface::class));

        self::assertSame(
            2,
            $plugin->afterExecute($this->createMock(BulkInventoryTransfer::class), 2, ['SKU-1', 'SKU-2'])
        );
    }

    public function testTransferInventoryPartiallyDispatchesSku(): void
    {
        $enabled = $this->createMock(GetEnabledStoreIds::class);
        $enabled->method('execute')->willReturn([1]);
        $dispatch = $this->createMock(DispatchPurge::class);
        $dispatch->expects(self::once())->method('execute')->with(['SKU-1']);
        $transfer = $this->createMock(PartialInventoryTransferItemInterface::class);
        $transfer->method('getSku')->willReturn('SKU-1');

        $plugin = new PurgeOnTransferInventoryPartially($enabled, $dispatch, $this->createMock(LoggerInterface::class));

        self::assertNull(
            $plugin->afterExecute($this->createMock(TransferInventoryPartially::class), null, $transfer)
        );
    }

    public function testBulkSourceUnassignDispatchesWhenDeleted(): void
    {
        $enabled = $this->createMock(GetEnabledStoreIds::class);
        $enabled->method('execute')->willReturn([1]);
        $dispatch = $this->createMock(DispatchPurge::class);
        $dispatch->expects(self::once())->method('execute')->with(['SKU-1']);

        $plugin = new PurgeOnBulkSourceUnassign($enabled, $dispatch, $this->createMock(LoggerInterface::class));

        self::assertSame(
            1,
            $plugin->afterExecute($this->createMock(BulkSourceUnassign::class), 1, ['SKU-1'])
        );
    }

    public function testDecrementSourceItemQtyDispatchesDecrementedSkus(): void
    {
        $enabled = $this->createMock(GetEnabledStoreIds::class);
        $enabled->method('execute')->willReturn([1]);
        $dispatch = $this->createMock(DispatchPurge::class);
        $dispatch->expects(self::once())->method('execute')->with(['SKU-1']);
        $sourceItem = $this->createMock(SourceItemInterface::class);
        $sourceItem->method('getSku')->willReturn('SKU-1');

        $plugin = new PurgeOnDecrementSourceItemQty($enabled, $dispatch, $this->createMock(LoggerInterface::class));

        self::assertNull(
            $plugin->afterExecute(
                $this->createMock(DecrementQtyForMultipleSourceItem::class),
                null,
                [['source_item' => $sourceItem, 'qty_to_decrement' => 1.0]]
            )
        );
    }
}
