<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Setup\Patch\Schema;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryIndexer\Indexer\InventoryIndexer;
use Magento\InventoryIndexer\Model\StockIndexTableNameResolverInterface;
use Magento\InventoryMultiDimensionalIndexerApi\Model\Alias;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexNameBuilder;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexStructureInterface;

/**
 * Replaces the Default Stock MySQL VIEW with an ordinary MSI index table.
 */
class ReplaceLegacyStockStatusViewWithIndexTable implements SchemaPatchInterface
{
    private const BATCH_SIZE = 5000;

    /**
     * @param ResourceConnection $resourceConnection
     * @param DefaultStockProviderInterface $defaultStockProvider
     * @param StockIndexTableNameResolverInterface $stockIndexTableNameResolver
     * @param IndexNameBuilder $indexNameBuilder
     * @param IndexStructureInterface $indexStructure
     * @param IndexerRegistry $indexerRegistry
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly DefaultStockProviderInterface $defaultStockProvider,
        private readonly StockIndexTableNameResolverInterface $stockIndexTableNameResolver,
        private readonly IndexNameBuilder $indexNameBuilder,
        private readonly IndexStructureInterface $indexStructure,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $stockId = $this->defaultStockProvider->getId();
        $tableName = $this->stockIndexTableNameResolver->execute($stockId);

        if ($this->isView($tableName)) {
            $this->replaceViewWithSeededIndexTable($stockId, $tableName);
        } else {
            $indexName = $this->indexNameBuilder
                ->setIndexId(InventoryIndexer::INDEXER_ID)
                ->addDimension('stock_', (string)$stockId)
                ->setAlias(Alias::ALIAS_MAIN)
                ->build();
            if (!$this->indexStructure->isExist($indexName, ResourceConnection::DEFAULT_CONNECTION)) {
                $this->indexStructure->create($indexName, ResourceConnection::DEFAULT_CONNECTION);
            }
        }

        $this->indexerRegistry->get(InventoryIndexer::INDEXER_ID)->invalidate();

        return $this;
    }

    /**
     * Seed a replica index table from the legacy view in batches, then swap it in place of the view.
     *
     * @param int $stockId
     * @param string $tableName
     * @return void
     */
    private function replaceViewWithSeededIndexTable(int $stockId, string $tableName): void
    {
        $connection = $this->resourceConnection->getConnection();
        $replicaIndexName = $this->indexNameBuilder
            ->setIndexId(InventoryIndexer::INDEXER_ID)
            ->addDimension('stock_', (string)$stockId)
            ->setAlias(Alias::ALIAS_REPLICA)
            ->build();
        $replicaTableName = $tableName . '_' . Alias::ALIAS_REPLICA;

        if ($this->indexStructure->isExist($replicaIndexName, ResourceConnection::DEFAULT_CONNECTION)) {
            $this->indexStructure->delete($replicaIndexName, ResourceConnection::DEFAULT_CONNECTION);
        }
        $this->indexStructure->create($replicaIndexName, ResourceConnection::DEFAULT_CONNECTION);

        $swapped = false;
        try {
            $this->copyViewRowsInBatches($tableName, $replicaTableName);
            //phpcs:ignore Magento2.SQL.RawQuery.FoundRawSql
            $connection->query('DROP VIEW ' . $connection->quoteIdentifier($tableName));
            $connection->renameTable($replicaTableName, $tableName);
            $swapped = true;
        } finally {
            if (!$swapped
                && $this->indexStructure->isExist($replicaIndexName, ResourceConnection::DEFAULT_CONNECTION)
            ) {
                $this->indexStructure->delete($replicaIndexName, ResourceConnection::DEFAULT_CONNECTION);
            }
        }
    }

    /**
     * Copy rows from the legacy stock view to the replica index table in keyset-paginated batches.
     *
     * @param string $sourceView
     * @param string $targetTable
     * @return void
     */
    private function copyViewRowsInBatches(string $sourceView, string $targetTable): void
    {
        $connection = $this->resourceConnection->getConnection();
        $lastSku = null;

        while (true) {
            $select = $connection->select()
                ->from($sourceView, ['sku', 'quantity', 'is_salable'])
                ->where('sku IS NOT NULL')
                ->where('sku != ?', '')
                ->order('sku ASC')
                ->limit(self::BATCH_SIZE);
            if ($lastSku !== null) {
                $select->where('sku > ?', $lastSku);
            }

            $rows = $connection->fetchAll($select);
            if ($rows === []) {
                break;
            }

            $connection->insertOnDuplicate($targetTable, $rows, ['quantity', 'is_salable']);
            $lastRow = end($rows);
            $lastSku = (string)$lastRow['sku'];
        }
    }

    /**
     * Whether the relation exists and is a VIEW rather than a base table.
     *
     * @param string $tableName
     * @return bool
     */
    private function isView(string $tableName): bool
    {
        $row = $this->resourceConnection->getConnection()->fetchRow('SHOW FULL TABLES LIKE ?', [$tableName]);

        return $row !== false && (string)array_values($row)[1] === 'VIEW';
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [
            InitializeDefaultStock::class,
        ];
    }
}
