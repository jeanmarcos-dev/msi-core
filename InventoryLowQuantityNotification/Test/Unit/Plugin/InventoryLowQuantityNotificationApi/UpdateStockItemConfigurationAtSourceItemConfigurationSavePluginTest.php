<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryLowQuantityNotification\Test\Unit\Plugin\InventoryLowQuantityNotificationApi;

use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\InventoryConfiguration\Model\ResourceModel\StockItemConfiguration as StockItemConfigurationResource;
use Magento\InventoryConfiguration\Model\StockItemConfiguration\CacheStorage;
// phpcs:ignore Generic.Files.LineLength.TooLong
use Magento\InventoryLowQuantityNotification\Plugin\InventoryLowQuantityNotificationApi\UpdateStockItemConfigurationAtSourceItemConfigurationSavePlugin;
use Magento\InventoryLowQuantityNotificationApi\Api\Data\SourceItemConfigurationInterface;
use Magento\InventoryLowQuantityNotificationApi\Api\SourceItemConfigurationsSaveInterface;
use PHPUnit\Framework\TestCase;

class UpdateStockItemConfigurationAtSourceItemConfigurationSavePluginTest extends TestCase
{
    public function testBatchesUpsertForDefaultSourceItemsAndClearsCache(): void
    {
        $isSingleSource = $this->createMock(IsSingleSourceModeInterface::class);
        $isSingleSource->method('execute')->willReturn(false);

        $defaultSource = $this->createMock(DefaultSourceProviderInterface::class);
        $defaultSource->method('getCode')->willReturn('default');

        $resource = $this->createMock(StockItemConfigurationResource::class);
        $resource->expects(self::once())
            ->method('save')
            ->with([
                ['sku' => 'SKU-1', 'notify_stock_qty' => 15.0, 'use_config_notify_stock_qty' => 0],
                ['sku' => 'SKU-2', 'notify_stock_qty' => 0.0, 'use_config_notify_stock_qty' => 0],
                ['sku' => 'SKU-3', 'notify_stock_qty' => 1, 'use_config_notify_stock_qty' => 1],
            ]);

        $deleted = [];
        $cacheStorage = $this->createMock(CacheStorage::class);
        $cacheStorage->expects(self::exactly(3))
            ->method('delete')
            ->willReturnCallback(static function (string $sku) use (&$deleted): void {
                $deleted[] = $sku;
            });

        $plugin = new UpdateStockItemConfigurationAtSourceItemConfigurationSavePlugin(
            $isSingleSource,
            $defaultSource,
            $resource,
            $cacheStorage
        );

        $plugin->afterExecute(
            $this->createMock(SourceItemConfigurationsSaveInterface::class),
            null,
            [
                $this->configItem('default', 'SKU-1', 15.0),
                $this->configItem('other', 'SKU-OTHER', 9.0),
                $this->configItem('default', 'SKU-2', 0.0),
                $this->configItem('default', 'SKU-3', null),
            ]
        );

        self::assertSame(['SKU-1', 'SKU-2', 'SKU-3'], $deleted);
    }

    private function configItem(string $sourceCode, string $sku, ?float $notifyQty): SourceItemConfigurationInterface
    {
        $item = $this->createMock(SourceItemConfigurationInterface::class);
        $item->method('getSourceCode')->willReturn($sourceCode);
        $item->method('getSku')->willReturn($sku);
        $item->method('getNotifyStockQty')->willReturn($notifyQty);

        return $item;
    }
}
