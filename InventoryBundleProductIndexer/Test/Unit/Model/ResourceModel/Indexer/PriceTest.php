<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryBundleProductIndexer\Test\Unit\Model\ResourceModel\Indexer;

use Magento\Bundle\Model\ResourceModel\Indexer\Price as BundlePriceIndexer;
use Magento\InventoryBundleProductIndexer\Model\ResourceModel\Indexer\Price;
use PHPUnit\Framework\TestCase;

class PriceTest extends TestCase
{
    public function testExtendsCoreBundlePriceIndexer(): void
    {
        self::assertTrue(is_subclass_of(Price::class, BundlePriceIndexer::class));
    }
}
