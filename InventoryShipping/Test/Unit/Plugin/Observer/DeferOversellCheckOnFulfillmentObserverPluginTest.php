<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryShipping\Test\Unit\Plugin\Observer;

use Magento\Framework\Event\Observer as EventObserver;
use Magento\Framework\Event\ObserverInterface;
use Magento\InventorySales\Model\SourceReservation\DeferredOversellCheck;
use Magento\InventoryShipping\Plugin\Observer\DeferOversellCheckOnFulfillmentObserverPlugin;
use PHPUnit\Framework\TestCase;

class DeferOversellCheckOnFulfillmentObserverPluginTest extends TestCase
{
    public function testWrapsObserverExecutionInBeginAndEnd(): void
    {
        $events = [];
        $deferred = $this->createMock(DeferredOversellCheck::class);
        $deferred->expects(self::once())->method('begin')->willReturnCallback(static function () use (&$events): void {
            $events[] = 'begin';
        });
        $deferred->expects(self::once())->method('end')->willReturnCallback(static function () use (&$events): void {
            $events[] = 'end';
        });

        $plugin = new DeferOversellCheckOnFulfillmentObserverPlugin($deferred);
        $plugin->aroundExecute(
            $this->createMock(ObserverInterface::class),
            static function () use (&$events): void {
                $events[] = 'proceed';
            },
            $this->createMock(EventObserver::class)
        );

        self::assertSame(['begin', 'proceed', 'end'], $events);
    }

    public function testEndsDeferredScopeWhenProceedThrows(): void
    {
        $deferred = $this->createMock(DeferredOversellCheck::class);
        $deferred->expects(self::once())->method('begin');
        $deferred->expects(self::once())->method('end');

        $plugin = new DeferOversellCheckOnFulfillmentObserverPlugin($deferred);
        $this->expectException(\RuntimeException::class);

        $plugin->aroundExecute(
            $this->createMock(ObserverInterface::class),
            static function (): void {
                throw new \RuntimeException('shipment failed');
            },
            $this->createMock(EventObserver::class)
        );
    }
}
