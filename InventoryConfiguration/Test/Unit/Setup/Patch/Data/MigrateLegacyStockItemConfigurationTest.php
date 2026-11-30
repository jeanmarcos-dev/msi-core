<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryConfiguration\Test\Unit\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryConfiguration\Setup\Patch\Data\MigrateLegacyStockItemConfiguration;
use PHPUnit\Framework\TestCase;

class MigrateLegacyStockItemConfigurationTest extends TestCase
{
    public function testBatchesByItemIdAndFiltersNullOrEmptySkus(): void
    {
        $wheres = [];
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $select->method('limit')->willReturnSelf();
        $select->method('where')->willReturnCallback(
            function (string $cond, $value = null) use ($select, &$wheres): Select {
                $wheres[] = [$cond, $value];
                return $select;
            }
        );

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchCol')->willReturnOnConsecutiveCalls(['1', '5000'], ['5001', '7500'], []);
        $connection->expects(self::exactly(2))->method('insertFromSelect')->willReturn('INSERT SQL');
        $connection->expects(self::exactly(2))->method('query')->with('INSERT SQL');

        $moduleDataSetup = $this->createMock(ModuleDataSetupInterface::class);
        $moduleDataSetup->method('getConnection')->willReturn($connection);
        $moduleDataSetup->method('getTable')->willReturnArgument(0);

        $defaultStockProvider = $this->createMock(DefaultStockProviderInterface::class);
        $defaultStockProvider->method('getId')->willReturn(1);

        $patch = new MigrateLegacyStockItemConfiguration($moduleDataSetup, $defaultStockProvider);
        self::assertSame($patch, $patch->apply());

        $whereConditions = array_column($wheres, 0);
        self::assertContains('product.sku IS NOT NULL', $whereConditions);
        self::assertContains('product.sku != ?', $whereConditions);
        self::assertContains('legacy.item_id >= ?', $whereConditions);
        self::assertContains('legacy.item_id <= ?', $whereConditions);
    }
}
