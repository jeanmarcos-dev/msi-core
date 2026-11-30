<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Setup\Patch\Schema;

use Magento\InventoryCatalog\Model\ResourceModel\LegacyStockWriteTriggers;
use Magento\InventoryCatalog\Setup\Patch\Schema\DropLegacyStockWriteTriggers;
use Magento\InventoryCatalog\Setup\Patch\Schema\RecreateLegacyStockWriteTriggers;
use PHPUnit\Framework\TestCase;

class DropLegacyStockWriteTriggersTest extends TestCase
{
    public function testApplyDropsTriggersWhenPresent(): void
    {
        $triggers = $this->createMock(LegacyStockWriteTriggers::class);
        $triggers->method('hasAnyInstalled')->willReturn(true);
        $triggers->expects(self::once())->method('remove');

        $patch = new DropLegacyStockWriteTriggers($triggers);
        self::assertSame($patch, $patch->apply());
    }

    public function testApplyIsNoOpWhenNoTriggersExist(): void
    {
        $triggers = $this->createMock(LegacyStockWriteTriggers::class);
        $triggers->method('hasAnyInstalled')->willReturn(false);
        $triggers->expects(self::never())->method('remove');

        $patch = new DropLegacyStockWriteTriggers($triggers);
        self::assertSame($patch, $patch->apply());
        self::assertSame([RecreateLegacyStockWriteTriggers::class], DropLegacyStockWriteTriggers::getDependencies());
    }
}
