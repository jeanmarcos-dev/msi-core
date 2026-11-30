<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Unit\Model\SourceReservation;

use Magento\Framework\Api\AbstractSimpleObject;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationBuilderInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventorySales\Model\SalesEventToArrayConverter;
use Magento\InventorySales\Model\SourceReservation\AllocateItemsToSources;
use Magento\InventorySales\Model\SourceReservation\DistributeCompensationToSources;
use Magento\InventorySales\Model\SourceReservation\PlaceSourceAwareReservationsForSalesEvent;
use Magento\InventorySalesApi\Api\Data\ItemToSellInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventExtensionInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterface;
use Magento\InventorySalesApi\Api\GetStockBySalesChannelInterface;
use PHPUnit\Framework\TestCase;

class PlaceSourceAwareReservationsForSalesEventTest extends TestCase
{
    public function testForwardsPreferredSourceCodeFromSalesEventExtension(): void
    {
        $reservationBuilder = $this->createMock(ReservationBuilderInterface::class);
        $reservationBuilder->method('setSku')->willReturnSelf();
        $reservationBuilder->method('setQuantity')->willReturnSelf();
        $reservationBuilder->method('setStockId')->willReturnSelf();
        $reservationBuilder->method('setMetadata')->willReturnSelf();
        $reservationBuilder->method('setSourceCode')->willReturnSelf();
        $reservationBuilder->method('setObjectIncrementId')->willReturnSelf();
        $reservationBuilder->method('build')->willReturn($this->createMock(ReservationInterface::class));

        $appendReservations = $this->createMock(AppendReservationsInterface::class);
        $getStockBySalesChannel = $this->createMock(GetStockBySalesChannelInterface::class);
        $getProductTypesBySkus = $this->createMock(GetProductTypesBySkusInterface::class);
        $isSourceItemManagementAllowed = $this->createMock(
            IsSourceItemManagementAllowedForProductTypeInterface::class
        );
        $serializer = $this->createMock(SerializerInterface::class);
        $salesEventToArrayConverter = $this->createMock(SalesEventToArrayConverter::class);
        $allocateItemsToSources = $this->createMock(AllocateItemsToSources::class);
        $distributeCompensationToSources = $this->createMock(DistributeCompensationToSources::class);

        $stock = $this->createMock(StockInterface::class);
        $stock->method('getStockId')->willReturn(5);
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $getStockBySalesChannel->method('execute')->with($salesChannel)->willReturn($stock);

        $item = $this->createMock(ItemToSellInterface::class);
        $item->method('getSku')->willReturn('SKU-1');
        $item->method('getQuantity')->willReturn(2.0);

        $getProductTypesBySkus->method('execute')->with(['SKU-1'])->willReturn(['SKU-1' => 'simple']);
        $isSourceItemManagementAllowed->method('execute')->with('simple')->willReturn(true);

        $extension = new class (['objectIncrementId' => '000000100', 'source_code' => 'slr_b']) extends
            AbstractSimpleObject implements
            SalesEventExtensionInterface
        {
        };
        $salesEvent = $this->createMock(SalesEventInterface::class);
        $salesEvent->method('getExtensionAttributes')->willReturn($extension);

        $salesEventToArrayConverter->method('execute')->with($salesEvent)->willReturn([
            'event_type' => SalesEventInterface::EVENT_SHIPMENT_CREATED,
            'object_type' => SalesEventInterface::OBJECT_TYPE_ORDER,
            'object_id' => '100',
            'object_increment_id' => '000000100',
        ]);
        $serializer->method('serialize')->willReturn('{}');

        $allocateItemsToSources->method('execute')->with([], 5)->willReturn([]);
        $distributeCompensationToSources
            ->expects(self::once())
            ->method('execute')
            ->with(['SKU-1' => 2.0], 5, '000000100', 'slr_b')
            ->willReturn(['SKU-1' => [['source_code' => 'slr_b', 'quantity' => 2.0]]]);

        $reservationBuilder->expects(self::once())->method('setSourceCode')->with('slr_b');
        $appendReservations->expects(self::once())->method('execute');

        $subject = new PlaceSourceAwareReservationsForSalesEvent(
            $reservationBuilder,
            $appendReservations,
            $getStockBySalesChannel,
            $getProductTypesBySkus,
            $isSourceItemManagementAllowed,
            $serializer,
            $salesEventToArrayConverter,
            $allocateItemsToSources,
            $distributeCompensationToSources
        );
        $subject->execute([$item], $salesChannel, $salesEvent);
    }
}
