<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryShipping\Test\Unit\Model;

use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterfaceFactory;
use Magento\InventorySalesApi\Api\Data\SalesEventExtensionFactory;
use Magento\InventorySalesApi\Api\Data\SalesEventExtensionInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterface;
use Magento\InventorySalesApi\Api\Data\SalesEventInterfaceFactory;
use Magento\InventoryShipping\Model\SourceDeductionRequestFromShipmentFactory;
use Magento\InventorySourceDeductionApi\Model\SourceDeductionRequestInterface;
use Magento\InventorySourceDeductionApi\Model\SourceDeductionRequestInterfaceFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Shipment;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\TestCase;

class SourceDeductionRequestFromShipmentFactoryTest extends TestCase
{
    public function testSetsSourceCodeOnSalesEventExtension(): void
    {
        $request = $this->createMock(SourceDeductionRequestInterface::class);
        $requestFactory = $this->createMock(SourceDeductionRequestInterfaceFactory::class);
        $salesChannel = $this->createMock(SalesChannelInterface::class);
        $salesChannelFactory = $this->createMock(SalesChannelInterfaceFactory::class);
        $salesEvent = $this->createMock(SalesEventInterface::class);
        $salesEventFactory = $this->createMock(SalesEventInterfaceFactory::class);
        $website = $this->createMock(WebsiteInterface::class);
        $websiteRepository = $this->createMock(WebsiteRepositoryInterface::class);
        $extension = $this->createMock(SalesEventExtensionInterface::class);
        $extensionFactory = $this->createMock(SalesEventExtensionFactory::class);

        $store = $this->createMock(Store::class);
        $store->method('getWebsiteId')->willReturn(1);
        $order = $this->createMock(Order::class);
        $order->method('getStore')->willReturn($store);
        $order->method('getIncrementId')->willReturn('000000123');
        $shipment = $this->createMock(Shipment::class);
        $shipment->method('getOrder')->willReturn($order);
        $shipment->method('getOrderId')->willReturn(42);

        $extensionFactory->expects(self::once())
            ->method('create')
            ->with([
                'data' => [
                    'objectIncrementId' => '000000123',
                    'source_code' => 'slr_b',
                ],
            ])
            ->willReturn($extension);

        $salesEventFactory->method('create')->willReturn($salesEvent);
        $salesEvent->expects(self::once())->method('setExtensionAttributes')->with($extension);

        $website->method('getCode')->willReturn('base');
        $websiteRepository->method('getById')->with(1)->willReturn($website);
        $salesChannelFactory->method('create')->willReturn($salesChannel);
        $requestFactory->method('create')->willReturn($request);

        $factory = new SourceDeductionRequestFromShipmentFactory(
            $requestFactory,
            $salesChannelFactory,
            $salesEventFactory,
            $websiteRepository,
            $extensionFactory
        );

        self::assertSame($request, $factory->execute($shipment, 'slr_b', []));
    }
}
