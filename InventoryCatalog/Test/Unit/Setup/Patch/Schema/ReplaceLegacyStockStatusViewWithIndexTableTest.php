<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Setup\Patch\Schema;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\InventoryCatalog\Setup\Patch\Schema\ReplaceLegacyStockStatusViewWithIndexTable;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryIndexer\Model\StockIndexTableNameResolverInterface;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexName;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexNameBuilder;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexStructureInterface;
use PHPUnit\Framework\TestCase;

class ReplaceLegacyStockStatusViewWithIndexTableTest extends TestCase
{
    public function testSeedsReplicaFromViewBeforeDroppingViewAndRenaming(): void
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'where', 'order', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }

        $operations = [];
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('fetchRow')->willReturn(['Tables_in_db' => 'inventory_stock_1', 'Table_type' => 'VIEW']);
        $connection->method('select')->willReturn($select);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $v) => '`' . $v . '`');
        $connection->method('fetchAll')->willReturnOnConsecutiveCalls(
            [['sku' => 'SKU-1', 'quantity' => 10.0, 'is_salable' => 1]],
            []
        );
        $connection->method('insertOnDuplicate')->willReturnCallback(
            function (string $table, array $rows) use (&$operations): int {
                $operations[] = ['insert', $table, $rows];
                return count($rows);
            }
        );
        $connection->method('query')->willReturnCallback(
            function (string $sql) use (&$operations) {
                $operations[] = ['query', $sql];
                return null;
            }
        );
        $connection->method('renameTable')->willReturnCallback(
            function (string $old, string $new) use (&$operations): bool {
                $operations[] = ['rename', $old, $new];
                return true;
            }
        );

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);

        $defaultStockProvider = $this->createMock(DefaultStockProviderInterface::class);
        $defaultStockProvider->method('getId')->willReturn(1);

        $tableNameResolver = $this->createMock(StockIndexTableNameResolverInterface::class);
        $tableNameResolver->method('execute')->with(1)->willReturn('inventory_stock_1');

        $indexName = $this->createMock(IndexName::class);
        $indexNameBuilder = $this->createMock(IndexNameBuilder::class);
        $indexNameBuilder->method('setIndexId')->willReturnSelf();
        $indexNameBuilder->method('addDimension')->willReturnSelf();
        $indexNameBuilder->method('setAlias')->willReturnSelf();
        $indexNameBuilder->method('build')->willReturn($indexName);

        $indexStructure = $this->createMock(IndexStructureInterface::class);
        $indexStructure->method('isExist')->willReturn(false);
        $indexStructure->expects(self::once())
            ->method('create')
            ->with($indexName, ResourceConnection::DEFAULT_CONNECTION);

        $indexer = $this->createMock(IndexerInterface::class);
        $indexer->expects(self::once())->method('invalidate');
        $indexerRegistry = $this->createMock(IndexerRegistry::class);
        $indexerRegistry->method('get')->willReturn($indexer);

        $patch = new ReplaceLegacyStockStatusViewWithIndexTable(
            $resourceConnection,
            $defaultStockProvider,
            $tableNameResolver,
            $indexNameBuilder,
            $indexStructure,
            $indexerRegistry
        );
        $patch->apply();

        self::assertSame('insert', $operations[0][0]);
        self::assertSame('inventory_stock_1_replica', $operations[0][1]);
        self::assertSame(['query', 'DROP VIEW `inventory_stock_1`'], $operations[1]);
        self::assertSame(['rename', 'inventory_stock_1_replica', 'inventory_stock_1'], $operations[2]);
    }
}
