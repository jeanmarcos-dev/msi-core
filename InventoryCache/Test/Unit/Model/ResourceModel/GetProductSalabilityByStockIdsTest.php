<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCache\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\InventoryCache\Model\ResourceModel\GetProductSalabilityByStockIds;
use Magento\InventoryIndexer\Model\StockIndexTableNameResolverInterface;
use PHPUnit\Framework\TestCase;

class GetProductSalabilityByStockIdsTest extends TestCase
{
    public function testReturnsEmptyMapWhenStockIndexTableDoesNotExistYet(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::exactly(2))
            ->method('isTableExists')
            ->willReturnCallback(static fn (string $table): bool => $table === 'inventory_stock_5');
        $connection->expects(self::once())->method('select')->willReturn($select);
        $connection->expects(self::once())->method('fetchPairs')->with($select)->willReturn([1 => '1', 2 => '0']);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $resolver = $this->createMock(StockIndexTableNameResolverInterface::class);
        $resolver->method('execute')
            ->willReturnMap([
                [99, 'inventory_stock_99'],
                [5, 'inventory_stock_5'],
            ]);

        $reader = new GetProductSalabilityByStockIds($resource, $resolver, 'catalog_product_entity');

        self::assertSame([99 => [], 5 => [1 => 1, 2 => 0]], $reader->execute([99, 5]));
    }
}
