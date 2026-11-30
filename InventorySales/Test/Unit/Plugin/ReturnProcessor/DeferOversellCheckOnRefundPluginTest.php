<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Unit\Plugin\ReturnProcessor;

use Magento\InventorySales\Model\ReturnProcessor\DeductSourceItemQuantityOnRefund;
use Magento\InventorySales\Model\SourceReservation\DeferredOversellCheck;
use Magento\InventorySales\Plugin\ReturnProcessor\DeferOversellCheckOnRefundPlugin;
use Magento\Sales\Api\Data\OrderInterface;
use PHPUnit\Framework\TestCase;

class DeferOversellCheckOnRefundPluginTest extends TestCase
{
    public function testWrapsRefundExecutionInBeginAndEnd(): void
    {
        $events = [];
        $deferred = $this->createMock(DeferredOversellCheck::class);
        $deferred->expects(self::once())->method('begin')->willReturnCallback(static function () use (&$events): void {
            $events[] = 'begin';
        });
        $deferred->expects(self::once())->method('end')->willReturnCallback(static function () use (&$events): void {
            $events[] = 'end';
        });

        $plugin = new DeferOversellCheckOnRefundPlugin($deferred);
        $plugin->aroundExecute(
            $this->createMock(DeductSourceItemQuantityOnRefund::class),
            static function () use (&$events): void {
                $events[] = 'proceed';
            },
            $this->createMock(OrderInterface::class),
            [],
            []
        );

        self::assertSame(['begin', 'proceed', 'end'], $events);
    }

    public function testEndsDeferredScopeWhenProceedThrows(): void
    {
        $deferred = $this->createMock(DeferredOversellCheck::class);
        $deferred->expects(self::once())->method('begin');
        $deferred->expects(self::once())->method('end');

        $plugin = new DeferOversellCheckOnRefundPlugin($deferred);
        $this->expectException(\RuntimeException::class);

        $plugin->aroundExecute(
            $this->createMock(DeductSourceItemQuantityOnRefund::class),
            static function (): void {
                throw new \RuntimeException('refund failed');
            },
            $this->createMock(OrderInterface::class),
            [],
            []
        );
    }
}
