<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryImportExport\Test\Unit\Plugin\Import;

use Magento\CatalogImportExport\Model\Import\Product\SkuStorage;
use Magento\CatalogImportExport\Model\StockItemProcessorInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Validation\ValidationException;
use Magento\Inventory\Model\ResourceModel\SourceItem;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\Data\SourceItemInterfaceFactory;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\InventoryImportExport\Plugin\Import\SourceItemImporter;
use Magento\InventoryIndexer\Indexer\CompositeProductsIndexer;
use Magento\InventoryIndexer\Indexer\SourceItem\SourceItemIndexer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SourceItemImporter class.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SourceItemImporterTest extends TestCase
{
    /**
     * @var SourceItemsSaveInterface|MockObject
     */
    private $sourceItemsSaveMock;

    /**
     * @var SourceItemInterfaceFactory|MockObject
     */
    private $sourceItemFactoryMock;

    /**
     * @var DefaultSourceProviderInterface|MockObject
     */
    private $defaultSourceMock;

    /**
     * @var ResourceConnection|MockObject
     */
    private $sourceItemResourceModelMock;

    /**
     * @var SourceItemImporter
     */
    private $plugin;

    /**
     * @var StockItemProcessorInterface|MockObject
     */
    private $stockItemProcessorMock;

    /**
     * @var SourceItemInterface|MockObject
     */
    private $sourceItemMock;

    /**
     * @var IsSingleSourceModeInterface|MockObject
     */
    private $isSingleSourceModeMock;

    /**
     * @var CompositeProductsIndexer|MockObject
     */
    private $compositeProductsIndexerMock;

    /**
     * @var SkuStorage|MockObject
     */
    private SkuStorage $skuStorageMock;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->sourceItemsSaveMock = $this->createMock(SourceItemsSaveInterface::class);
        $this->sourceItemFactoryMock = $this->createMock(SourceItemInterfaceFactory::class);
        $this->defaultSourceMock = $this->createMock(DefaultSourceProviderInterface::class);
        $this->sourceItemResourceModelMock = $this->createMock(SourceItem::class);
        $this->stockItemProcessorMock = $this->createMock(StockItemProcessorInterface::class);
        $this->sourceItemMock = $this->createMock(SourceItemInterface::class);
        $this->isSingleSourceModeMock = $this->createMock(IsSingleSourceModeInterface::class);
        $this->compositeProductsIndexerMock = $this->createMock(CompositeProductsIndexer::class);

        $this->skuStorageMock = $this->createMock(SkuStorage::class);

        $this->plugin = new SourceItemImporter(
            $this->sourceItemsSaveMock,
            $this->sourceItemFactoryMock,
            $this->defaultSourceMock,
            $this->isSingleSourceModeMock,
            $this->skuStorageMock,
            $this->sourceItemResourceModelMock,
            $this->createMock(SourceItemIndexer::class),
            $this->compositeProductsIndexerMock,
        );
    }

    /**
     * @param string $sku
     * @param string $sourceCode
     * @param float $quantity
     * @param int $isInStock
     * @param array $existingSkus
     * @throws CouldNotSaveException
     * @throws InputException
     * @throws ValidationException
     */
    #[DataProvider('sourceItemDataProvider')]
    public function testAfterImportForMultipleSource(
        string $sku,
        string $sourceCode,
        float $quantity,
        int $isInStock,
        array $existingSkus
    ): void {
        $stockData = [
            $sku => [
                'qty' => $quantity,
                'is_in_stock' => $isInStock,
                'product_id' => 1,
                'website_id' => 0,
                'stock_id' => 1,
            ]
        ];

        $this->sourceItemResourceModelMock->expects($this->once())
            ->method('findAllBySkus')
            ->willReturn([
                ['sku' => $sku, 'source_code' => 'default', 'source_item_id' => 1, 'quantity' => $quantity]
            ]);

        $this->skuStorageMock->method('get')->willReturnCallback(function ($sku) use ($existingSkus) {
            $skuLowered = strtolower($sku);

            return $existingSkus[$skuLowered] ?? null;
        });

        $this->skuStorageMock->method('has')->willReturnCallback(function ($sku) use ($existingSkus) {
            $skuLowered = strtolower($sku);

            return isset($existingSkus[$skuLowered]);
        });

        $this->defaultSourceMock->expects($this->once())->method('getCode')->willReturn($sourceCode);
        $this->sourceItemMock->expects($this->once())->method('setSku')->with($sku)
            ->willReturnSelf();
        $this->sourceItemMock->expects($this->once())->method('setSourceCode')->with($sourceCode)
            ->willReturnSelf();
        $this->sourceItemMock->expects($this->once())->method('setQuantity')->with($quantity)
            ->willReturnSelf();
        $this->sourceItemMock->expects($this->once())->method('setStatus')->with($isInStock)
            ->willReturnSelf();
        $this->sourceItemFactoryMock->expects($this->once())->method('create')
            ->willReturn($this->sourceItemMock);

        if ($existingSkus) {
            $this->isSingleSourceModeMock->expects($this->atLeastOnce())->method('execute')->willReturn(false);
        }

        $this->sourceItemMock->expects($this->any())->method('getSku')->willReturn($sku);

        if (!$existingSkus) {
            $this->sourceItemsSaveMock->expects($this->once())->method('execute')->with([$this->sourceItemMock])
                ->willReturnSelf();
        }
        $this->compositeProductsIndexerMock->expects($this->once())->method('reindexList')->with([$sku]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            $stockData,
            [$sku => ['sku' => $sku, 'qty' => $quantity]]
        );
    }

    public function testItKeepsTheStoredQuantityWhenTheImportRowCarriesNoQty(): void
    {
        $sku = 'simple';
        $this->stubDefaultSourceItem($sku, 3.0);
        $this->stubSourceItemCreation();
        $this->isSingleSourceModeMock->method('execute')->willReturn(false);

        $this->sourceItemMock->expects(self::once())->method('setQuantity')->with(3.0)->willReturnSelf();
        $this->sourceItemsSaveMock->expects(self::once())->method('execute')->with([$this->sourceItemMock]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 0.0, 'is_in_stock' => 0]],
            [$sku => ['sku' => $sku, 'out_of_stock_qty' => 2]]
        );
    }

    public function testItWritesTheImportedQuantityWhenTheRowCarriesOne(): void
    {
        $sku = 'simple';
        $this->stubDefaultSourceItem($sku, 3.0);
        $this->stubSourceItemCreation();
        $this->isSingleSourceModeMock->method('execute')->willReturn(false);

        $this->sourceItemMock->expects(self::once())->method('setQuantity')->with(7.0)->willReturnSelf();
        $this->sourceItemsSaveMock->expects(self::once())->method('execute')->with([$this->sourceItemMock]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 7.0, 'is_in_stock' => 1]],
            [$sku => ['sku' => $sku, 'qty' => 7]]
        );
    }

    public function testItDoesNotLoadStoredSourceItemsInSingleSourceModeWhenEveryRowCarriesQuantityAndStatus(): void
    {
        $sku = 'simple';
        $this->skuStorageMock->method('has')->willReturn(true);
        $this->defaultSourceMock->method('getCode')->willReturn('default');
        $this->isSingleSourceModeMock->method('execute')->willReturn(true);
        $this->stubSourceItemCreation();

        $this->sourceItemResourceModelMock->expects(self::never())->method('findAllBySkus');
        $this->sourceItemMock->expects(self::once())->method('setQuantity')->with(9.0)->willReturnSelf();
        $this->sourceItemMock->expects(self::once())->method('setStatus')->with(1)->willReturnSelf();
        $this->sourceItemsSaveMock->expects(self::once())->method('execute')->with([$this->sourceItemMock]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 9.0, 'is_in_stock' => 1]],
            [$sku => ['sku' => $sku, 'qty' => 9, 'is_in_stock' => 1]]
        );
    }

    public function testItPreservesStoredStatusWhenImportRowOmitsIsInStock(): void
    {
        $sku = 'simple';
        $this->sourceItemResourceModelMock->method('findAllBySkus')->willReturn([
            [
                'sku' => $sku,
                'source_code' => 'default',
                'source_item_id' => 1,
                'quantity' => 5.0,
                'status' => 1,
            ]
        ]);
        $this->skuStorageMock->method('has')->willReturn(true);
        $this->defaultSourceMock->method('getCode')->willReturn('default');
        $this->isSingleSourceModeMock->method('execute')->willReturn(true);
        $this->sourceItemFactoryMock->method('create')->willReturn($this->sourceItemMock);
        $this->sourceItemMock->method('setSku')->willReturnSelf();
        $this->sourceItemMock->method('setSourceCode')->willReturnSelf();
        $this->sourceItemMock->expects(self::once())->method('setQuantity')->with(12.0)->willReturnSelf();
        $this->sourceItemMock->expects(self::once())->method('setStatus')->with(1)->willReturnSelf();
        $this->sourceItemsSaveMock->expects(self::once())->method('execute')->with([$this->sourceItemMock]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 12.0]],
            [$sku => ['sku' => $sku, 'qty' => '12']]
        );
    }

    public function testItAppliesRecalculatedStatusWhenThresholdConfigChanges(): void
    {
        $sku = 'simple';
        $this->sourceItemResourceModelMock->method('findAllBySkus')->willReturn([
            [
                'sku' => $sku,
                'source_code' => 'default',
                'source_item_id' => 1,
                'quantity' => 3.0,
                'status' => 0,
            ]
        ]);
        $this->skuStorageMock->method('has')->willReturn(true);
        $this->defaultSourceMock->method('getCode')->willReturn('default');
        $this->isSingleSourceModeMock->method('execute')->willReturn(false);
        $this->sourceItemFactoryMock->method('create')->willReturn($this->sourceItemMock);
        $this->sourceItemMock->method('setSku')->willReturnSelf();
        $this->sourceItemMock->method('setSourceCode')->willReturnSelf();
        $this->sourceItemMock->expects(self::once())->method('setQuantity')->with(3.0)->willReturnSelf();
        $this->sourceItemMock->expects(self::once())->method('setStatus')->with(1)->willReturnSelf();
        $this->sourceItemsSaveMock->expects(self::once())->method('execute')->with([$this->sourceItemMock]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 3.0, 'is_in_stock' => 1, 'stock_status_changed_auto' => 1]],
            [$sku => ['sku' => $sku, 'out_of_stock_qty' => '2']]
        );
    }

    public function testItWritesExplicitZeroQuantityInMultiSourceMode(): void
    {
        $sku = 'simple';
        $this->sourceItemResourceModelMock->method('findAllBySkus')->willReturn([
            [
                'sku' => $sku,
                'source_code' => 'warehouse',
                'source_item_id' => 2,
                'quantity' => 10.0,
                'status' => 1,
            ]
        ]);
        $this->skuStorageMock->method('has')->willReturn(true);
        $this->defaultSourceMock->method('getCode')->willReturn('default');
        $this->isSingleSourceModeMock->method('execute')->willReturn(false);
        $this->stubSourceItemCreation();
        $this->sourceItemMock->expects(self::once())->method('setQuantity')->with(0.0)->willReturnSelf();
        $this->sourceItemsSaveMock->expects(self::once())->method('execute')->with([$this->sourceItemMock]);

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 0.0, 'is_in_stock' => 0]],
            [$sku => ['sku' => $sku, 'qty' => '0', 'is_in_stock' => '0']]
        );
    }

    public function testItLeavesTheDefaultSourceItemAloneWhenTheImportRowCarriesNoStockColumn(): void
    {
        $sku = 'simple';
        $this->stubDefaultSourceItem($sku, 100.0);
        $this->isSingleSourceModeMock->method('execute')->willReturn(true);

        $this->sourceItemFactoryMock->expects(self::never())->method('create');
        $this->sourceItemsSaveMock->expects(self::never())->method('execute');

        $this->plugin->afterProcess(
            $this->stockItemProcessorMock,
            '',
            [$sku => ['qty' => 100.0, 'is_in_stock' => 0]],
            [$sku => ['sku' => $sku, 'name' => 'Updated name']]
        );
    }

    private function stubDefaultSourceItem(string $sku, float $quantity): void
    {
        $this->sourceItemResourceModelMock->method('findAllBySkus')->willReturn([
            ['sku' => $sku, 'source_code' => 'default', 'source_item_id' => 1, 'quantity' => $quantity]
        ]);
        $this->skuStorageMock->method('has')->willReturn(true);
        $this->defaultSourceMock->method('getCode')->willReturn('default');
    }

    private function stubSourceItemCreation(): void
    {
        $this->sourceItemFactoryMock->method('create')->willReturn($this->sourceItemMock);
        $this->sourceItemMock->method('setSku')->willReturnSelf();
        $this->sourceItemMock->method('setSourceCode')->willReturnSelf();
        $this->sourceItemMock->method('setStatus')->willReturnSelf();
    }

    /**
     * Source item data provider
     *
     * @return array[]
     */
    public static function sourceItemDataProvider(): array
    {
        return [
            'non-default existing source code with 0 quantity for existing product' => [
                'simple', 'default', 0.0, 0, ['simple' => 'default']
            ],
            'non-default existing source code with quantity > 1 for existing product' => [
                'simple', 'default', 25.0, 1, []
            ],
            'default existing source code with 0 quantity for existing product' => [
                'simple', 'default', 0.0, 0, ['simple' => 'default']
            ],
            'default existing source code with quantity > 1 for existing product' => [
                'simple', 'default', 100.0, 1, []
            ],
            'default source code with 0 quantity for new product' => [
                'simple', 'default', 0.0, 0, []
            ],
            'default source code with quantity > 1 for new product' => [
                'simple', 'default', 100.0, 1, []
            ],
        ];
    }
}
