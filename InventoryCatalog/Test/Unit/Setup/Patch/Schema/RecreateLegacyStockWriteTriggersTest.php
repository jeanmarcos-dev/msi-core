<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Setup\Patch\Schema;

use Exception;
use Magento\InventoryCatalog\Model\ResourceModel\LegacyStockWriteTriggers;
use Magento\InventoryCatalog\Setup\Patch\Schema\DetectLegacyStockWrites;
use Magento\InventoryCatalog\Setup\Patch\Schema\RecreateLegacyStockWriteTriggers;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RecreateLegacyStockWriteTriggersTest extends TestCase
{
    /**
     * @var LegacyStockWriteTriggers|MockObject
     */
    private $triggers;

    /**
     * @var RecreateLegacyStockWriteTriggers
     */
    private $patch;

    protected function setUp(): void
    {
        $this->triggers = $this->createMock(LegacyStockWriteTriggers::class);
        $this->patch = new RecreateLegacyStockWriteTriggers($this->triggers);
    }

    public function testApplyReinstallsOnlyWhenTriggersAreAlreadyPresent(): void
    {
        $this->triggers->method('hasAnyInstalled')->willReturn(true);
        $this->triggers->expects(self::once())->method('install');

        self::assertSame($this->patch, $this->patch->apply());
    }

    public function testApplyIsNoOpWhenTriggersAreNotInstalled(): void
    {
        $this->triggers->method('hasAnyInstalled')->willReturn(false);
        $this->triggers->expects(self::never())->method('install');

        self::assertSame($this->patch, $this->patch->apply());
    }

    public function testApplyPropagatesPrivilegeErrorsSoPatchRemainsRetryable(): void
    {
        $this->triggers->method('hasAnyInstalled')->willReturn(true);
        $this->triggers->method('install')->willThrowException(new Exception('no TRIGGER privilege'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('no TRIGGER privilege');

        $this->patch->apply();
    }

    public function testItDependsOnTheFirstInstallation(): void
    {
        self::assertSame([DetectLegacyStockWrites::class], RecreateLegacyStockWriteTriggers::getDependencies());
        self::assertSame([], $this->patch->getAliases());
    }
}
