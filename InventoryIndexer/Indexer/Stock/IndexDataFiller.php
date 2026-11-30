<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Indexer\Stock;

use ArrayIterator;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryConfigurationApi\Model\GetAllowedProductTypesForSourceItemManagementInterface;
use Magento\InventoryIndexer\Indexer\SiblingProductsProvidersPool;
use Magento\InventoryIndexer\Indexer\SourceItem\SkuListInStock;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexAlias;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexHandlerInterface;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexName;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class IndexDataFiller
{
    /**
     * @param ReservationsIndexTable $reservationsIndexTable
     * @param PrepareReservationsIndexData $prepareReservationsIndexData
     * @param GetProductTypesBySkusInterface $getProductTypesBySkus
     * @param GetAllowedProductTypesForSourceItemManagementInterface $getSourceItemManagementProductTypes
     * @param DataProvider $dataProvider
     * @param IndexHandlerInterface $indexStructureHandler
     * @param SiblingProductsProvidersPool $siblingProductsProvidersPool
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly ReservationsIndexTable $reservationsIndexTable,
        private readonly PrepareReservationsIndexData $prepareReservationsIndexData,
        private readonly GetProductTypesBySkusInterface $getProductTypesBySkus,
        private readonly GetAllowedProductTypesForSourceItemManagementInterface $getSourceItemManagementProductTypes,
        private readonly DataProvider $dataProvider,
        private readonly IndexHandlerInterface $indexStructureHandler,
        private readonly SiblingProductsProvidersPool $siblingProductsProvidersPool,
        private readonly ResourceConnection $resourceConnection,
    ) {
    }

    /**
     * Fill index with data.
     *
     * @param IndexName $indexName
     * @param SkuListInStock $skuListInStock
     * @param string $connectionName
     * @return void
     */
    public function fillIndex(IndexName $indexName, SkuListInStock $skuListInStock, string $connectionName): void
    {
        $stockId = $skuListInStock->getStockId();
        $useTempTable = $this->canUseTemporaryTable($connectionName);
        if ($useTempTable) {
            $this->reservationsIndexTable->createTable($stockId);
        }

        try {
            if ($useTempTable) {
                $this->prepareReservationsIndexData->execute($stockId);
            }

            $skuList = $skuListInStock->getSkuList();
            [$composableSkus, $compositeSkusByTypes] = $this->fillPrimaryIndex(
                $indexName,
                $stockId,
                $skuList,
                $connectionName
            );
            $compositeSkusByTypes = $this->mergeSiblingSkus($composableSkus, $compositeSkusByTypes);
            $this->fillCompositeIndex($indexName, $stockId, $compositeSkusByTypes, (bool)$skuList, $connectionName);
        } finally {
            if ($useTempTable) {
                $this->reservationsIndexTable->dropTable($stockId);
            }
        }
    }

    /**
     * Fill stock index rows for composable (source-managed) SKUs and return composable and composite SKU groups.
     *
     * @param IndexName $indexName
     * @param int $stockId
     * @param string[] $skuList
     * @param string $connectionName
     * @return array
     */
    private function fillPrimaryIndex(
        IndexName $indexName,
        int $stockId,
        array $skuList,
        string $connectionName
    ): array {
        if (!$skuList) {
            $data = $this->dataProvider->getData($stockId);
            $this->indexStructureHandler->saveIndex($indexName, new ArrayIterator($data), $connectionName);

            return [array_map('strval', array_keys($data)), []];
        }

        [$composableSkus, $compositeSkusByTypes] = $this->partitionSkusByManagement($skuList);
        if ($composableSkus) {
            $data = $this->dataProvider->getData($stockId, $composableSkus);
            $this->replaceRows($indexName, $composableSkus, $data, $connectionName);
        }

        return [$composableSkus, $compositeSkusByTypes];
    }

    /**
     * Partition a SKU list into source-item-managed SKUs and composite SKUs grouped by product type.
     *
     * @param string[] $skuList
     * @return array
     */
    private function partitionSkusByManagement(array $skuList): array
    {
        $productTypesBySkus = $this->getProductTypesBySkus->execute($skuList);
        $productSkusByTypes = [];
        foreach ($productTypesBySkus as $sku => $type) {
            if ($type !== null) {
                $productSkusByTypes[$type][] = (string)$sku;
            }
        }

        $sourceItemManagementTypes = $this->getSourceItemManagementProductTypes->execute();
        $composableSkusByTypes = array_intersect_key(
            $productSkusByTypes,
            array_flip($sourceItemManagementTypes)
        );
        $compositeSkusByTypes = array_diff_key($productSkusByTypes, $composableSkusByTypes);

        return [array_merge([], ...array_values($composableSkusByTypes)), $compositeSkusByTypes];
    }

    /**
     * Merge parent composite SKUs resolved from updated composable children into the type map.
     *
     * @param string[] $composableSkus
     * @param array $compositeSkusByTypes
     * @return array
     */
    private function mergeSiblingSkus(array $composableSkus, array $compositeSkusByTypes): array
    {
        $siblingsGroupedByType = $this->siblingProductsProvidersPool->getSiblingsGroupedByType($composableSkus);
        foreach ($siblingsGroupedByType as $productType => $siblingSkus) {
            $compositeSkusByTypes[$productType] = isset($compositeSkusByTypes[$productType])
                ? array_map(
                    'strval',
                    array_keys(array_flip($compositeSkusByTypes[$productType]) + array_flip($siblingSkus))
                )
                : array_map('strval', $siblingSkus);
        }

        return $compositeSkusByTypes;
    }

    /**
     * Write index rows for composite products grouped by product type.
     *
     * @param IndexName $indexName
     * @param int $stockId
     * @param array $compositeSkusByTypes
     * @param bool $isPartial
     * @param string $connectionName
     * @return void
     */
    private function fillCompositeIndex(
        IndexName $indexName,
        int $stockId,
        array $compositeSkusByTypes,
        bool $isPartial,
        string $connectionName
    ): void {
        $indexAlias = IndexAlias::from($indexName->getAlias()->getValue());
        foreach ($compositeSkusByTypes as $productType => $skus) {
            $data = $this->dataProvider->getSiblingsData($stockId, $productType, $skus, $indexAlias);
            if ($isPartial) {
                $this->replaceRows($indexName, $skus, $data, $connectionName);
            } else {
                $this->indexStructureHandler->saveIndex($indexName, new ArrayIterator($data), $connectionName);
            }
        }
    }

    /**
     * Allow temporary table DDL only outside active database transactions for GTID consistency.
     *
     * @param string $connectionName
     * @return bool
     */
    private function canUseTemporaryTable(string $connectionName): bool
    {
        if ($this->resourceConnection->getConnection($connectionName)->getTransactionLevel() > 0) {
            return false;
        }
        if ($connectionName !== ResourceConnection::DEFAULT_CONNECTION
            && $this->resourceConnection->getConnection(ResourceConnection::DEFAULT_CONNECTION)
                ->getTransactionLevel() > 0
        ) {
            return false;
        }

        return true;
    }

    /**
     * Replace the rows of the given SKUs atomically, joining the caller's transaction when there is one.
     *
     * @param IndexName $indexName
     * @param string[] $skus
     * @param array $data
     * @param string $connectionName
     * @return void
     */
    private function replaceRows(IndexName $indexName, array $skus, array $data, string $connectionName): void
    {
        $connection = $this->resourceConnection->getConnection($connectionName);
        $ownsTransaction = $connection->getTransactionLevel() === 0;
        if ($ownsTransaction) {
            $connection->beginTransaction();
        }
        try {
            $this->indexStructureHandler->cleanIndex($indexName, new ArrayIterator($skus), $connectionName);
            $this->indexStructureHandler->saveIndex($indexName, new ArrayIterator($data), $connectionName);
        } catch (\Throwable $exception) {
            if ($ownsTransaction) {
                $this->rollBack($connection);
            }
            throw $exception;
        }
        if ($ownsTransaction) {
            $connection->commit();
        }
    }

    /**
     * Roll back without letting a failed rollback hide the exception that caused it.
     *
     * @param AdapterInterface $connection
     * @return void
     */
    private function rollBack(AdapterInterface $connection): void
    {
        try {
            $connection->rollBack();
        } catch (\Throwable) {
            return;
        }
    }
}
