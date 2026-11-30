<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Plugin\InventorySalesApi\StockResolver;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\InventoryApi\Api\Data\StockInterface;
use Magento\InventoryApi\Api\StockRepositoryInterface;
use Magento\InventoryCatalog\Plugin\InventorySalesApi\StockResolver\AdaptStockResolverToAdminWebsitePlugin;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventorySalesApi\Api\Data\SalesChannelInterface;
use Magento\InventorySalesApi\Api\GetStockBySalesChannelInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use PHPUnit\Framework\TestCase;

class AdaptStockResolverToAdminWebsitePluginTest extends TestCase
{
    public function testUsesExplicitAdminSalesChannelAssignmentBeforeDefaultStockFallback(): void
    {
        $assignedStock = $this->createMock(StockInterface::class);
        $defaultStockProvider = $this->createMock(DefaultStockProviderInterface::class);
        $defaultStockProvider->expects(self::never())->method('getId');
        $stockRepository = $this->createMock(StockRepositoryInterface::class);
        $stockRepository->expects(self::never())->method('get');

        $plugin = new AdaptStockResolverToAdminWebsitePlugin($defaultStockProvider, $stockRepository);
        $result = $plugin->aroundExecute(
            $this->createMock(GetStockBySalesChannelInterface::class),
            static fn (): StockInterface => $assignedStock,
            $this->salesChannel(SalesChannelInterface::TYPE_WEBSITE, WebsiteInterface::ADMIN_CODE)
        );

        self::assertSame($assignedStock, $result);
    }

    public function testFallsBackToDefaultStockWhenAdminWebsiteIsUnassigned(): void
    {
        $defaultStock = $this->createMock(StockInterface::class);
        $defaultStockProvider = $this->createMock(DefaultStockProviderInterface::class);
        $defaultStockProvider->method('getId')->willReturn(1);
        $stockRepository = $this->createMock(StockRepositoryInterface::class);
        $stockRepository->expects(self::once())->method('get')->with(1)->willReturn($defaultStock);

        $plugin = new AdaptStockResolverToAdminWebsitePlugin($defaultStockProvider, $stockRepository);
        $result = $plugin->aroundExecute(
            $this->createMock(GetStockBySalesChannelInterface::class),
            static function (): StockInterface {
                throw new NoSuchEntityException(__('No linked stock found'));
            },
            $this->salesChannel(SalesChannelInterface::TYPE_WEBSITE, WebsiteInterface::ADMIN_CODE)
        );

        self::assertSame($defaultStock, $result);
    }

    public function testThrowsClearMessageWhenAdminUnassignedAndDefaultStockDeleted(): void
    {
        $defaultStockProvider = $this->createMock(DefaultStockProviderInterface::class);
        $defaultStockProvider->method('getId')->willReturn(1);
        $stockRepository = $this->createMock(StockRepositoryInterface::class);
        $stockRepository->method('get')->with(1)->willThrowException(new NoSuchEntityException(__('Missing')));

        $plugin = new AdaptStockResolverToAdminWebsitePlugin($defaultStockProvider, $stockRepository);

        $this->expectException(NoSuchEntityException::class);
        $this->expectExceptionMessage('Assign the admin website to an existing stock.');

        $plugin->aroundExecute(
            $this->createMock(GetStockBySalesChannelInterface::class),
            static function (): StockInterface {
                throw new NoSuchEntityException(__('No linked stock found'));
            },
            $this->salesChannel(SalesChannelInterface::TYPE_WEBSITE, WebsiteInterface::ADMIN_CODE)
        );
    }

    private function salesChannel(string $type, string $code): SalesChannelInterface
    {
        $channel = $this->createMock(SalesChannelInterface::class);
        $channel->method('getType')->willReturn($type);
        $channel->method('getCode')->willReturn($code);

        return $channel;
    }
}
