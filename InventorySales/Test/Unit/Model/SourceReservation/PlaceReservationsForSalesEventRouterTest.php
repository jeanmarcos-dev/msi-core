<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Unit\Model\SourceReservation;

use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;
use Magento\InventorySales\Model\PlaceReservationsForSalesEvent;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetPendingSourceReservations;
use Magento\InventorySales\Model\SalesEventToArrayConverter;
use Magento\InventorySales\Model\SourceReservation\PlaceReservationsForSalesEventRouter;
use Magento\InventorySales\Model\SourceReservation\PlaceSourceAwareReservationsForSalesEvent;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterface;
use Magento\InventorySalesApi\Api\GetStockBySalesChannelInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PlaceReservationsForSalesEventRouterTest extends TestCase
{
    /**
     * @var PlaceReservationsForSalesEvent|MockObject
     */
    private $legacyPlaceReservations;

    /**
     * @var PlaceSourceAwareReservationsForSalesEvent|MockObject
     */
    private $sourceAwarePlaceReservations;

    /**
     * @var SourceReservationsConfig|MockObject
     */
    private $sourceReservationsConfig;

    /**
     * @var GetStockBySalesChannelInterface|MockObject
     */
    private $getStockBySalesChannel;

    /**
     * @var GetPendingSourceReservations|MockObject
     */
    private $getPendingSourceReservations;

    /**
     * @var SalesEventToArrayConverter|MockObject
     */
    private $salesEventToArrayConverter;

    /**
     * @var PlaceReservationsForSalesEventRouter
     */
    private $router;

    protected function setUp(): void
    {
        $this->legacyPlaceReservations = $this->createMock(PlaceReservationsForSalesEvent::class);
        $this->sourceAwarePlaceReservations = $this->createMock(PlaceSourceAwareReservationsForSalesEvent::class);
        $this->sourceReservationsConfig = $this->createMock(SourceReservationsConfig::class);
        $this->getStockBySalesChannel = $this->createMock(GetStockBySalesChannelInterface::class);
        $this->getPendingSourceReservations = $this->createMock(GetPendingSourceReservations::class);
        $this->salesEventToArrayConverter = $this->createMock(SalesEventToArrayConverter::class);

        $stock = $this->createMock(StockInterface::class);
        $stock->method('getStockId')->willReturn(5);
        $this->getStockBySalesChannel->method('execute')->willReturn($stock);

        $this->router = new PlaceReservationsForSalesEventRouter(
            $this->legacyPlaceReservations,
            $this->sourceAwarePlaceReservations,
            $this->sourceReservationsConfig,
            $this->getStockBySalesChannel,
            $this->getPendingSourceReservations,
            $this->salesEventToArrayConverter
        );
    }

    public function testDelegatesToLegacyImplementationWhenFlagIsOff(): void
    {
        $items = [$this->createMock(ItemToSellInterface::class)];
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesEvent = $this->createMock(SalesEventInterface::class);

        $this->sourceReservationsConfig->method('isEnabled')->willReturn(false);
        $this->legacyPlaceReservations
            ->expects(self::once())
            ->method('execute')
            ->with($items, $salesChannel, $salesEvent);
        $this->sourceAwarePlaceReservations->expects(self::never())->method('execute');

        $this->router->execute($items, $salesChannel, $salesEvent);
    }

    public function testDelegatesToSourceAwareImplementationWhenFlagIsOn(): void
    {
        $items = [$this->createMock(ItemToSellInterface::class)];
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesEvent = $this->createMock(SalesEventInterface::class);

        $this->sourceReservationsConfig->method('isEnabled')->willReturn(true);
        $this->sourceAwarePlaceReservations
            ->expects(self::once())
            ->method('execute')
            ->with($items, $salesChannel, $salesEvent);
        $this->legacyPlaceReservations->expects(self::never())->method('execute');

        $this->router->execute($items, $salesChannel, $salesEvent);
    }

    public function testRoutesCompensationToSourceAwareWhenOrderHasOpenSourceReservationsAndFlagIsOff(): void
    {
        $item = $this->createMock(ItemToSellInterface::class);
        $item->method('getSku')->willReturn('SKU-1');
        $item->method('getQuantity')->willReturn(3.0);
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesEvent = $this->createMock(SalesEventInterface::class);

        $this->sourceReservationsConfig->method('isEnabled')->willReturn(false);
        $this->salesEventToArrayConverter->method('execute')
            ->with($salesEvent)
            ->willReturn(['object_increment_id' => '000000123']);
        $this->getPendingSourceReservations->expects(self::once())
            ->method('execute')
            ->with('000000123', ['SKU-1'], 5)
            ->willReturn(['SKU-1' => ['slr_a' => -3.0]]);
        $this->sourceAwarePlaceReservations->expects(self::once())
            ->method('execute')
            ->with([$item], $salesChannel, $salesEvent);
        $this->legacyPlaceReservations->expects(self::never())->method('execute');

        $this->router->execute([$item], $salesChannel, $salesEvent);
    }

    public function testKeepsCompensationOnLegacyWhenNoOpenSourceReservationsExistAndFlagIsOff(): void
    {
        $item = $this->createMock(ItemToSellInterface::class);
        $item->method('getSku')->willReturn('SKU-1');
        $item->method('getQuantity')->willReturn(3.0);
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesEvent = $this->createMock(SalesEventInterface::class);

        $this->sourceReservationsConfig->method('isEnabled')->willReturn(false);
        $this->salesEventToArrayConverter->method('execute')
            ->with($salesEvent)
            ->willReturn(['object_increment_id' => '000000123']);
        $this->getPendingSourceReservations->expects(self::once())
            ->method('execute')
            ->with('000000123', ['SKU-1'], 5)
            ->willReturn([]);
        $this->legacyPlaceReservations->expects(self::once())
            ->method('execute')
            ->with([$item], $salesChannel, $salesEvent);
        $this->sourceAwarePlaceReservations->expects(self::never())->method('execute');

        $this->router->execute([$item], $salesChannel, $salesEvent);
    }

    public function testKeepsNewDemandOnLegacyWhenFlagIsOff(): void
    {
        $item = $this->createMock(ItemToSellInterface::class);
        $item->method('getSku')->willReturn('SKU-1');
        $item->method('getQuantity')->willReturn(-3.0);
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesEvent = $this->createMock(SalesEventInterface::class);

        $this->sourceReservationsConfig->method('isEnabled')->willReturn(false);
        $this->getPendingSourceReservations->expects(self::never())->method('execute');
        $this->legacyPlaceReservations->expects(self::once())
            ->method('execute')
            ->with([$item], $salesChannel, $salesEvent);
        $this->sourceAwarePlaceReservations->expects(self::never())->method('execute');

        $this->router->execute([$item], $salesChannel, $salesEvent);
    }
}
