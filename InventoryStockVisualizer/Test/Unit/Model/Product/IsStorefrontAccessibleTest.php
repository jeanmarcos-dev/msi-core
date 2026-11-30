<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Test\Unit\Model\Product;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\InventoryStockVisualizer\Model\Config;
use Magento\InventoryStockVisualizer\Model\Product\IsStorefrontAccessible;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class IsStorefrontAccessibleTest extends TestCase
{
    public function testAllowsEnabledVisibleProductOnCurrentWebsite(): void
    {
        $product = $this->product(10, Status::STATUS_ENABLED, Visibility::VISIBILITY_BOTH, [1]);
        $guard = $this->guard($product, 1, 1);

        self::assertTrue($guard->execute('SKU-1'));
    }

    public function testRejectsDisabledProduct(): void
    {
        $product = $this->product(10, Status::STATUS_DISABLED, Visibility::VISIBILITY_BOTH, [1]);
        $guard = $this->guard($product, 1, 1);

        self::assertFalse($guard->execute('SKU-1', true));
    }

    public function testRejectsProductAssignedToOtherWebsite(): void
    {
        $product = $this->product(10, Status::STATUS_ENABLED, Visibility::VISIBILITY_BOTH, [2]);
        $guard = $this->guard($product, 1, 1);

        self::assertFalse($guard->execute('SKU-1', true));
    }

    public function testRejectsNotVisibleStandaloneProduct(): void
    {
        $product = $this->product(10, Status::STATUS_ENABLED, Visibility::VISIBILITY_NOT_VISIBLE, [1]);
        $guard = $this->guard($product, 1, 1, [], []);

        self::assertFalse($guard->execute('SKU-1', true));
    }

    public function testAllowsNotVisibleChildOfAccessibleConfigurableParentInVariantMode(): void
    {
        $child = $this->product(10, Status::STATUS_ENABLED, Visibility::VISIBILITY_NOT_VISIBLE, [1]);
        $parent = $this->product(99, Status::STATUS_ENABLED, Visibility::VISIBILITY_BOTH, [1]);
        $guard = $this->guard($child, 1, 1, [99], [99 => $parent], Config::COMPOSITE_MODE_VARIANT);

        self::assertTrue($guard->execute('SKU-1', true));
        self::assertFalse($guard->execute('SKU-1', false));
    }

    private function product(int $id, int $status, int $visibility, array $websiteIds): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getStatus')->willReturn($status);
        $product->method('getVisibility')->willReturn($visibility);
        $product->method('getWebsiteIds')->willReturn($websiteIds);

        return $product;
    }

    private function guard(
        Product $product,
        int $storeId,
        int $websiteId,
        array $parentIds = [],
        array $parentsById = [],
        string $configurableMode = Config::COMPOSITE_MODE_VARIANT
    ): IsStorefrontAccessible {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn($storeId);
        $store->method('getWebsiteId')->willReturn($websiteId);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $repo = $this->createMock(ProductRepositoryInterface::class);
        $repo->method('get')->willReturn($product);
        $repo->method('getById')->willReturnCallback(fn (int $id) => $parentsById[$id]);

        $configurable = $this->createMock(Configurable::class);
        $configurable->method('getParentIdsByChild')->willReturn($parentIds);

        $config = $this->createMock(Config::class);
        $config->method('getConfigurableMode')->willReturn($configurableMode);

        return new IsStorefrontAccessible($repo, $storeManager, $configurable, $config);
    }
}
