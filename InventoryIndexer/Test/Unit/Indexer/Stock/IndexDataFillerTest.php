<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Test\Unit\Indexer\Stock;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryConfigurationApi\Model\GetAllowedProductTypesForSourceItemManagementInterface;
use Magento\InventoryIndexer\Indexer\SiblingProductsProvidersPool;
use Magento\InventoryIndexer\Indexer\SourceItem\SkuListInStock;
use Magento\InventoryIndexer\Indexer\Stock\DataProvider;
use Magento\InventoryIndexer\Indexer\Stock\IndexDataFiller;
use Magento\InventoryIndexer\Indexer\Stock\PrepareReservationsIndexData;
use Magento\InventoryIndexer\Indexer\Stock\ReservationsIndexTable;
use Magento\InventoryMultiDimensionalIndexerApi\Model\Alias as IndexAliasModel;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexAlias;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexHandlerInterface;
use Magento\InventoryMultiDimensionalIndexerApi\Model\IndexName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[
    CoversClass(IndexDataFiller::class),
]
class IndexDataFillerTest extends TestCase
{
    /**
     * @var ReservationsIndexTable|MockObject
     */
    private $reservationsIndexTableMock;

    /**
     * @var PrepareReservationsIndexData|MockObject
     */
    private $prepareReservationsIndexDataMock;

    /**
     * @var GetProductTypesBySkusInterface|MockObject
     */
    private $getProductTypesBySkusMock;

    /**
     * @var DataProvider|MockObject
     */
    private $dataProviderMock;

    /**
     * @var IndexHandlerInterface|MockObject
     */
    private $indexStructureHandlerMock;

    /**
     * @var SiblingProductsProvidersPool|MockObject
     */
    private $siblingProductsProvidersPoolMock;

    /**
     * @var AdapterInterface|MockObject
     */
    private $connectionMock;

    /**
     * @var string[]
     */
    private $calls = [];

    /**
     * @var string
     */
    private $connectionName;

    /**
     * @var IndexDataFiller
     */
    private $indexDataFiller;

    protected function setUp(): void
    {
        $this->reservationsIndexTableMock = $this->createMock(ReservationsIndexTable::class);
        $this->prepareReservationsIndexDataMock = $this->createMock(PrepareReservationsIndexData::class);
        $this->getProductTypesBySkusMock = $this->createMock(GetProductTypesBySkusInterface::class);
        $getSourceItemManagementProductTypesMock = $this->createMock(
            GetAllowedProductTypesForSourceItemManagementInterface::class
        );
        $this->dataProviderMock = $this->createMock(DataProvider::class);
        $this->indexStructureHandlerMock = $this->createMock(IndexHandlerInterface::class);
        $this->siblingProductsProvidersPoolMock = $this->createMock(SiblingProductsProvidersPool::class);

        $getSourceItemManagementProductTypesMock->method('execute')->willReturn(['simple']);
        $this->connectionName = 'default';
        $this->connectionMock = $this->createMock(AdapterInterface::class);
        $resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $resourceConnectionMock->method('getConnection')->with($this->connectionName)
            ->willReturn($this->connectionMock);

        $this->indexDataFiller = new IndexDataFiller(
            $this->reservationsIndexTableMock,
            $this->prepareReservationsIndexDataMock,
            $this->getProductTypesBySkusMock,
            $getSourceItemManagementProductTypesMock,
            $this->dataProviderMock,
            $this->indexStructureHandlerMock,
            $this->siblingProductsProvidersPoolMock,
            $resourceConnectionMock,
        );
    }

    public function testFillIndexSimpleProducts(): void
    {
        $stockId = 2;
        $simpleSkuList = ['simple-1', 'simple-2'];

        $aliasMock = $this->createMock(IndexAliasModel::class);
        $aliasMock->method('getValue')->willReturn(IndexAlias::MAIN->value);
        $indexNameMock = $this->createMock(IndexName::class);
        $indexNameMock->method('getAlias')->willReturn($aliasMock);
        $skuListInStockMock = $this->createMock(SkuListInStock::class);
        $skuListInStockMock->method('getStockId')->willReturn($stockId);
        $skuListInStockMock->method('getSkuList')->willReturn($simpleSkuList);

        $this->reservationsIndexTableMock->expects(self::once())->method('createTable')->with($stockId);
        $this->prepareReservationsIndexDataMock->expects(self::once())->method('execute')->with($stockId);
        $this->reservationsIndexTableMock->expects(self::once())->method('dropTable')->with($stockId);

        $typesBySkus = [
            'simple-1' => 'simple',
            'simple-2' => 'simple',
        ];
        $this->getProductTypesBySkusMock->expects(self::once())
            ->method('execute')
            ->with($simpleSkuList)
            ->willReturn($typesBySkus);
        $data = [
            'simple-1' => ['sku' => 'simple-1', 'quantity' => 10, 'is_salable' => true],
            'simple-2' => ['sku' => 'simple-2', 'quantity' => 0, 'is_salable' => false],
        ];
        $this->dataProviderMock->expects(self::once())
            ->method('getData')
            ->with($stockId, $simpleSkuList)
            ->willReturn($data);
        $this->indexStructureHandlerMock->expects(self::once())
            ->method('cleanIndex')
            ->with($indexNameMock, new \ArrayIterator($simpleSkuList), $this->connectionName);
        $this->indexStructureHandlerMock->expects(self::once())
            ->method('saveIndex')
            ->with($indexNameMock, new \ArrayIterator($data), $this->connectionName);
        $this->siblingProductsProvidersPoolMock->expects(self::once())
            ->method('getSiblingsGroupedByType')
            ->with($simpleSkuList)
            ->willReturn([]);
        $this->dataProviderMock->expects(self::never())->method('getSiblingsData');

        $this->indexDataFiller->fillIndex($indexNameMock, $skuListInStockMock, $this->connectionName);
    }

    public function testFillIndexSimpleProductsWithParents(): void
    {
        $stockId = 2;
        $simpleSkuList = ['simple-1', 'simple-2'];

        $aliasMock = $this->createMock(IndexAliasModel::class);
        $aliasMock->method('getValue')->willReturn(IndexAlias::MAIN->value);
        $indexNameMock = $this->createMock(IndexName::class);
        $indexNameMock->method('getAlias')->willReturn($aliasMock);
        $skuListInStockMock = $this->createMock(SkuListInStock::class);
        $skuListInStockMock->method('getStockId')->willReturn($stockId);
        $skuListInStockMock->method('getSkuList')->willReturn($simpleSkuList);

        $this->reservationsIndexTableMock->expects(self::once())->method('createTable')->with($stockId);
        $this->prepareReservationsIndexDataMock->expects(self::once())->method('execute')->with($stockId);
        $this->reservationsIndexTableMock->expects(self::once())->method('dropTable')->with($stockId);

        $typesBySkus = [
            'simple-1' => 'simple',
            'simple-2' => 'simple',
        ];
        $this->getProductTypesBySkusMock->expects(self::once())
            ->method('execute')
            ->with($simpleSkuList)
            ->willReturn($typesBySkus);
        $simpleData = [
            'simple-1' => ['sku' => 'simple-1', 'quantity' => 10, 'is_salable' => true],
            'simple-2' => ['sku' => 'simple-2', 'quantity' => 0, 'is_salable' => false],
        ];
        $this->dataProviderMock->expects(self::once())
            ->method('getData')
            ->with($stockId, $simpleSkuList)
            ->willReturn($simpleData);
        $compositeSkuList = ['grouped-1', 'grouped-2'];
        $this->siblingProductsProvidersPoolMock->expects(self::once())
            ->method('getSiblingsGroupedByType')
            ->with($simpleSkuList)
            ->willReturn(['grouped' => $compositeSkuList]);
        $compositeData = [
            'grouped-1' => ['sku' => 'grouped-1', 'quantity' => 15, 'is_salable' => true],
            'grouped-2' => ['sku' => 'grouped-2', 'quantity' => 0, 'is_salable' => false],
        ];
        $this->dataProviderMock->expects(self::once())
            ->method('getSiblingsData')
            ->with($stockId, 'grouped', $compositeSkuList, IndexAlias::MAIN)
            ->willReturn($compositeData);

        $this->indexStructureHandlerMock->expects(self::exactly(2))
            ->method('cleanIndex')
            ->willReturnCallback(
                function (...$args) use ($indexNameMock, $simpleSkuList, $compositeSkuList) {
                    static $callIndex = 0;
                    $callIndex++;
                    self::assertEquals($indexNameMock, $args[0]);
                    self::assertEquals($this->connectionName, $args[2]);
                    if ($callIndex === 1) {
                        self::assertEquals(new \ArrayIterator($simpleSkuList), $args[1]);
                    } elseif ($callIndex === 2) {
                        self::assertEquals(new \ArrayIterator($compositeSkuList), $args[1]);
                    }
                }
            );
        $this->indexStructureHandlerMock->expects(self::exactly(2))
            ->method('saveIndex')
            ->willReturnCallback(
                function (...$args) use ($indexNameMock, $simpleData, $compositeData) {
                    static $callIndex = 0;
                    $callIndex++;
                    self::assertEquals($indexNameMock, $args[0]);
                    self::assertEquals($this->connectionName, $args[2]);
                    if ($callIndex === 1) {
                        self::assertEquals(new \ArrayIterator($simpleData), $args[1]);
                    } elseif ($callIndex === 2) {
                        self::assertEquals(new \ArrayIterator($compositeData), $args[1]);
                    }
                }
            );

        $this->indexDataFiller->fillIndex($indexNameMock, $skuListInStockMock, $this->connectionName);
    }

    public function testFillIndexCompositeProducts(): void
    {
        $stockId = 2;
        $compositeSkuList = ['bundle-1', 'bundle-2'];

        $aliasMock = $this->createMock(IndexAliasModel::class);
        $aliasMock->method('getValue')->willReturn(IndexAlias::MAIN->value);
        $indexNameMock = $this->createMock(IndexName::class);
        $indexNameMock->method('getAlias')->willReturn($aliasMock);
        $skuListInStockMock = $this->createMock(SkuListInStock::class);
        $skuListInStockMock->method('getStockId')->willReturn($stockId);
        $skuListInStockMock->method('getSkuList')->willReturn($compositeSkuList);

        $this->reservationsIndexTableMock->expects(self::once())->method('createTable')->with($stockId);
        $this->prepareReservationsIndexDataMock->expects(self::once())->method('execute')->with($stockId);
        $this->reservationsIndexTableMock->expects(self::once())->method('dropTable')->with($stockId);

        $typesBySkus = [
            'bundle-1' => 'bundle',
            'bundle-2' => 'bundle',
        ];
        $this->getProductTypesBySkusMock->expects(self::once())
            ->method('execute')
            ->with($compositeSkuList)
            ->willReturn($typesBySkus);
        $this->dataProviderMock->expects(self::never())->method('getData');
        $this->siblingProductsProvidersPoolMock->expects(self::once())
            ->method('getSiblingsGroupedByType')
            ->with([])
            ->willReturn([]);
        $data = [
            'bundle-1' => ['sku' => 'bundle-1', 'quantity' => 0, 'is_salable' => false],
            'bundle-2' => ['sku' => 'bundle-2', 'quantity' => 20, 'is_salable' => true],
        ];
        $this->dataProviderMock->expects(self::once())
            ->method('getSiblingsData')
            ->with($stockId, 'bundle', $compositeSkuList, IndexAlias::MAIN)
            ->willReturn($data);
        $this->indexStructureHandlerMock->expects(self::once())
            ->method('cleanIndex')
            ->with($indexNameMock, new \ArrayIterator($compositeSkuList), $this->connectionName);
        $this->indexStructureHandlerMock->expects(self::once())
            ->method('saveIndex')
            ->with($indexNameMock, new \ArrayIterator($data), $this->connectionName);

        $this->indexDataFiller->fillIndex($indexNameMock, $skuListInStockMock, $this->connectionName);
    }

    public function testFillIndexMixedProducts(): void
    {
        $stockId = 2;
        $skuList = ['bundle-1', 'simple-1', 'simple-2', 'grouped-1'];

        $aliasMock = $this->createMock(IndexAliasModel::class);
        $aliasMock->method('getValue')->willReturn(IndexAlias::MAIN->value);
        $indexNameMock = $this->createMock(IndexName::class);
        $indexNameMock->method('getAlias')->willReturn($aliasMock);
        $skuListInStockMock = $this->createMock(SkuListInStock::class);
        $skuListInStockMock->method('getStockId')->willReturn($stockId);
        $skuListInStockMock->method('getSkuList')->willReturn($skuList);

        $this->reservationsIndexTableMock->expects(self::once())->method('createTable')->with($stockId);
        $this->prepareReservationsIndexDataMock->expects(self::once())->method('execute')->with($stockId);
        $this->reservationsIndexTableMock->expects(self::once())->method('dropTable')->with($stockId);

        $typesBySkus = [
            'bundle-1' => 'bundle',
            'simple-1' => 'simple',
            'simple-2' => 'simple',
            'grouped-1' => 'grouped',
        ];
        $this->getProductTypesBySkusMock->expects(self::once())
            ->method('execute')
            ->with($skuList)
            ->willReturn($typesBySkus);
        $simpleData = [
            'simple-1' => ['sku' => 'simple-1', 'quantity' => 10, 'is_salable' => true],
            'simple-2' => ['sku' => 'simple-2', 'quantity' => 0, 'is_salable' => false],
        ];
        $this->dataProviderMock->expects(self::once())
            ->method('getData')
            ->with($stockId, ['simple-1', 'simple-2'])
            ->willReturn($simpleData);
        $this->siblingProductsProvidersPoolMock->expects(self::once())
            ->method('getSiblingsGroupedByType')
            ->with(['simple-1', 'simple-2'])
            ->willReturn(['bundle' => ['bundle-2', 'bundle-3'], 'grouped' => ['grouped-1', 'grouped-2']]);
        $bundleData = [
            'bundle-1' => ['sku' => 'bundle-1', 'quantity' => 15, 'is_salable' => true],
            'bundle-2' => ['sku' => 'bundle-2', 'quantity' => 25, 'is_salable' => true],
            'bundle-3' => ['sku' => 'bundle-3', 'quantity' => 0, 'is_salable' => false],
        ];
        $groupedData = [
            'grouped-1' => ['sku' => 'grouped-1', 'quantity' => 0, 'is_salable' => false],
            'grouped-2' => ['sku' => 'grouped-2', 'quantity' => 30, 'is_salable' => true],
        ];
        $this->dataProviderMock->expects(self::exactly(2))
            ->method('getSiblingsData')
            ->willReturnMap([
                [$stockId, 'bundle', ['bundle-1', 'bundle-2', 'bundle-3'], IndexAlias::MAIN, $bundleData],
                [$stockId, 'grouped', ['grouped-1', 'grouped-2'], IndexAlias::MAIN, $groupedData],
            ]);

        $this->indexStructureHandlerMock->expects(self::exactly(3))
            ->method('cleanIndex')
            ->willReturnCallback(
                function (...$args) use ($indexNameMock) {
                    static $callIndex = 0;
                    $callIndex++;
                    self::assertEquals($indexNameMock, $args[0]);
                    self::assertEquals($this->connectionName, $args[2]);
                    if ($callIndex === 1) {
                        self::assertEquals(new \ArrayIterator(['simple-1', 'simple-2']), $args[1]);
                    } elseif ($callIndex === 2) {
                        self::assertEquals(new \ArrayIterator(['bundle-1', 'bundle-2', 'bundle-3']), $args[1]);
                    } elseif ($callIndex === 3) {
                        self::assertEquals(new \ArrayIterator(['grouped-1', 'grouped-2']), $args[1]);
                    }
                }
            );
        $this->indexStructureHandlerMock->expects(self::exactly(3))
            ->method('saveIndex')
            ->willReturnCallback(
                function (...$args) use ($indexNameMock, $simpleData, $bundleData, $groupedData) {
                    static $callIndex = 0;
                    $callIndex++;
                    self::assertEquals($indexNameMock, $args[0]);
                    self::assertEquals($this->connectionName, $args[2]);
                    if ($callIndex === 1) {
                        self::assertEquals(new \ArrayIterator($simpleData), $args[1]);
                    } elseif ($callIndex === 2) {
                        self::assertEquals(new \ArrayIterator($bundleData), $args[1]);
                    } elseif ($callIndex === 3) {
                        self::assertEquals(new \ArrayIterator($groupedData), $args[1]);
                    }
                }
            );

        $this->indexDataFiller->fillIndex($indexNameMock, $skuListInStockMock, $this->connectionName);
    }

    public function testPartialReindexRunsEachPairInItsOwnTransaction(): void
    {
        $this->prepareSimpleAndGroupedReindex();
        $this->connectionMock->method('getTransactionLevel')->willReturn(0);
        $this->connectionMock->method('beginTransaction')->willReturnCallback(
            function () {
                $this->calls[] = 'begin';
                return $this->connectionMock;
            }
        );
        $this->connectionMock->method('commit')->willReturnCallback(
            function () {
                $this->calls[] = 'commit';
                return $this->connectionMock;
            }
        );
        $this->connectionMock->expects(self::never())->method('rollBack');

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['simple-1', 'grouped-1']),
            $this->connectionName
        );

        self::assertSame(
            ['begin', 'clean', 'save', 'commit', 'begin', 'clean', 'save', 'commit'],
            $this->calls
        );
    }

    public function testFailedSaveRollsBackOwnTransactionAndRethrowsSameException(): void
    {
        $failure = new \RuntimeException('deadlock');
        $this->prepareSimpleReindexWithFailingSave($failure);
        $this->connectionMock->method('getTransactionLevel')->willReturn(0);
        $this->connectionMock->expects(self::once())->method('beginTransaction');
        $this->connectionMock->expects(self::never())->method('commit');
        $this->connectionMock->expects(self::once())->method('rollBack');

        $this->expectExceptionObject($failure);

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['simple-1']),
            $this->connectionName
        );
    }

    public function testFailedRollbackDoesNotMaskTheSaveException(): void
    {
        $failure = new \RuntimeException('deadlock');
        $this->prepareSimpleReindexWithFailingSave($failure);
        $this->connectionMock->method('getTransactionLevel')->willReturn(0);
        $this->connectionMock->method('rollBack')->willThrowException(new \PDOException('gone away'));

        $this->expectExceptionObject($failure);

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['simple-1']),
            $this->connectionName
        );
    }

    public function testPartialReindexJoinsTheTransactionOfTheCaller(): void
    {
        $this->prepareSimpleAndGroupedReindex();
        $this->connectionMock->method('getTransactionLevel')->willReturn(1);
        $this->reservationsIndexTableMock->expects(self::never())->method('createTable');
        $this->prepareReservationsIndexDataMock->expects(self::never())->method('execute');
        $this->reservationsIndexTableMock->expects(self::never())->method('dropTable');
        $this->connectionMock->expects(self::never())->method('beginTransaction');
        $this->connectionMock->expects(self::never())->method('commit');
        $this->connectionMock->expects(self::never())->method('rollBack');

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['simple-1', 'grouped-1']),
            $this->connectionName
        );
    }

    public function testFailedSaveDropsTemporaryTableInFinallyOutsideTransaction(): void
    {
        $failure = new \RuntimeException('deadlock');
        $this->prepareSimpleReindexWithFailingSave($failure);
        $this->connectionMock->method('getTransactionLevel')->willReturn(0);
        $this->reservationsIndexTableMock->expects(self::once())->method('createTable')->with(2);
        $this->reservationsIndexTableMock->expects(self::once())->method('dropTable')->with(2);

        $this->expectExceptionObject($failure);

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['simple-1']),
            $this->connectionName
        );
    }

    public function testFailedSaveInsideTheTransactionOfTheCallerIsNotRolledBack(): void
    {
        $failure = new \RuntimeException('deadlock');
        $this->prepareSimpleReindexWithFailingSave($failure);
        $this->connectionMock->method('getTransactionLevel')->willReturn(1);
        $this->connectionMock->expects(self::never())->method('beginTransaction');
        $this->connectionMock->expects(self::never())->method('commit');
        $this->connectionMock->expects(self::never())->method('rollBack');

        $this->expectExceptionObject($failure);

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['simple-1']),
            $this->connectionName
        );
    }

    public function testFullReindexOpensNoTransaction(): void
    {
        $this->dataProviderMock->method('getData')->with(2)->willReturn(
            ['simple-1' => ['sku' => 'simple-1', 'quantity' => 10, 'is_salable' => true]]
        );
        $this->siblingProductsProvidersPoolMock->method('getSiblingsGroupedByType')->willReturn([]);
        $this->indexStructureHandlerMock->expects(self::never())->method('cleanIndex');
        $this->indexStructureHandlerMock->expects(self::once())->method('saveIndex');
        $this->connectionMock->expects(self::never())->method('beginTransaction');
        $this->connectionMock->expects(self::never())->method('commit');
        $this->connectionMock->expects(self::never())->method('rollBack');

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, []),
            $this->connectionName
        );
    }

    public function testPartialReindexPassesNumericSkusAsStringsToEveryQueryAndClean(): void
    {
        $this->getProductTypesBySkusMock->method('execute')->willReturn([
            '123' => 'simple',
            '0123' => 'simple',
            '456' => 'configurable',
        ]);
        $this->dataProviderMock->expects(self::once())
            ->method('getData')
            ->willReturnCallback(function (int $stockId, array $skus): array {
                self::assertSame(2, $stockId);
                self::assertSame(['123', '0123'], $skus);
                return [
                    '123' => ['sku' => '123', 'quantity' => 5, 'is_salable' => true],
                    '0123' => ['sku' => '0123', 'quantity' => 3, 'is_salable' => true],
                ];
            });
        $this->siblingProductsProvidersPoolMock->expects(self::once())
            ->method('getSiblingsGroupedByType')
            ->willReturnCallback(function (array $skus): array {
                self::assertSame(['123', '0123'], $skus);
                return ['configurable' => ['456', '789']];
            });
        $this->dataProviderMock->expects(self::once())
            ->method('getSiblingsData')
            ->willReturnCallback(function (int $stockId, string $type, array $skus): array {
                self::assertSame(2, $stockId);
                self::assertSame('configurable', $type);
                self::assertSame(['456', '789'], $skus);
                return [
                    '456' => ['sku' => '456', 'quantity' => 0, 'is_salable' => true],
                    '789' => ['sku' => '789', 'quantity' => 0, 'is_salable' => true],
                ];
            });
        $cleanedBatches = [];
        $this->indexStructureHandlerMock->expects(self::exactly(2))
            ->method('cleanIndex')
            ->willReturnCallback(function (IndexName $indexName, \Traversable $documents) use (&$cleanedBatches): void {
                $cleanedBatches[] = iterator_to_array($documents, false);
            });

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, ['123', '0123', '456']),
            $this->connectionName
        );

        self::assertSame([['123', '0123'], ['456', '789']], $cleanedBatches);
    }

    public function testFullReindexPassesNumericSkusAsStringsToSiblingProviders(): void
    {
        $this->dataProviderMock->method('getData')->with(2)->willReturn([
            '123' => ['sku' => '123', 'quantity' => 10, 'is_salable' => true],
            '0123' => ['sku' => '0123', 'quantity' => 5, 'is_salable' => true],
        ]);
        $this->siblingProductsProvidersPoolMock->expects(self::once())
            ->method('getSiblingsGroupedByType')
            ->willReturnCallback(function (array $skus): array {
                self::assertSame(['123', '0123'], $skus);
                return ['configurable' => [456]];
            });
        $this->dataProviderMock->expects(self::once())
            ->method('getSiblingsData')
            ->willReturnCallback(function (int $stockId, string $type, array $skus): array {
                self::assertSame(2, $stockId);
                self::assertSame('configurable', $type);
                self::assertSame(['456'], $skus);
                return ['456' => ['sku' => '456', 'quantity' => 0, 'is_salable' => true]];
            });

        $this->indexDataFiller->fillIndex(
            $this->createIndexName(),
            $this->createSkuListInStock(2, []),
            $this->connectionName
        );
    }

    private function createIndexName(): IndexName
    {
        $aliasMock = $this->createMock(IndexAliasModel::class);
        $aliasMock->method('getValue')->willReturn(IndexAlias::MAIN->value);
        $indexNameMock = $this->createMock(IndexName::class);
        $indexNameMock->method('getAlias')->willReturn($aliasMock);

        return $indexNameMock;
    }

    private function createSkuListInStock(int $stockId, array $skuList): SkuListInStock
    {
        $skuListInStockMock = $this->createMock(SkuListInStock::class);
        $skuListInStockMock->method('getStockId')->willReturn($stockId);
        $skuListInStockMock->method('getSkuList')->willReturn($skuList);

        return $skuListInStockMock;
    }

    private function prepareSimpleReindexWithFailingSave(\Throwable $failure): void
    {
        $this->getProductTypesBySkusMock->method('execute')->willReturn(['simple-1' => 'simple']);
        $this->dataProviderMock->method('getData')->willReturn(
            ['simple-1' => ['sku' => 'simple-1', 'quantity' => 10, 'is_salable' => true]]
        );
        $this->indexStructureHandlerMock->method('saveIndex')->willThrowException($failure);
    }

    private function prepareSimpleAndGroupedReindex(): void
    {
        $this->getProductTypesBySkusMock->method('execute')->willReturn(['simple-1' => 'simple']);
        $this->dataProviderMock->method('getData')->willReturn(
            ['simple-1' => ['sku' => 'simple-1', 'quantity' => 10, 'is_salable' => true]]
        );
        $this->siblingProductsProvidersPoolMock->method('getSiblingsGroupedByType')
            ->willReturn(['grouped' => ['grouped-1']]);
        $this->dataProviderMock->method('getSiblingsData')->willReturn(
            ['grouped-1' => ['sku' => 'grouped-1', 'quantity' => 10, 'is_salable' => true]]
        );
        $this->indexStructureHandlerMock->method('cleanIndex')->willReturnCallback(
            function () {
                $this->calls[] = 'clean';
            }
        );
        $this->indexStructureHandlerMock->method('saveIndex')->willReturnCallback(
            function () {
                $this->calls[] = 'save';
            }
        );
    }
}
