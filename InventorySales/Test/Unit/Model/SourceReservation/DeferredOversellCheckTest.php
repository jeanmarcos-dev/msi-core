<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Unit\Model\SourceReservation;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\InventorySales\Model\SourceReservation\DeferredOversellCheck;
use Magento\InventorySales\Model\SourceReservation\DetectSourceItemsOversell;
use PHPUnit\Framework\TestCase;

class DeferredOversellCheckTest extends TestCase
{
    public function testDefersDetectionUntilOutermostScopeEnds(): void
    {
        $detect = $this->createMock(DetectSourceItemsOversell::class);
        $detect->expects(self::once())
            ->method('execute')
            ->with([
                ['source_code' => 'slr_a', 'sku' => 'sku-1'],
                ['source_code' => 'slr_b', 'sku' => 'sku-2'],
            ]);

        $deferred = new DeferredOversellCheck($detect);
        self::assertInstanceOf(ResetAfterRequestInterface::class, $deferred);
        self::assertFalse($deferred->isDeferred());

        $deferred->begin();
        self::assertTrue($deferred->isDeferred());
        $deferred->collect([['source_code' => 'slr_a', 'sku' => 'sku-1']]);

        $deferred->begin();
        $deferred->collect([['source_code' => 'slr_b', 'sku' => 'sku-2']]);
        $deferred->end();
        self::assertTrue($deferred->isDeferred());

        $deferred->end();
        self::assertFalse($deferred->isDeferred());
    }

    public function testDoesNotCallDetectorWhenNothingWasCollected(): void
    {
        $detect = $this->createMock(DetectSourceItemsOversell::class);
        $detect->expects(self::never())->method('execute');

        $deferred = new DeferredOversellCheck($detect);
        $deferred->begin();
        $deferred->end();
    }

    public function testResetStateClearsDepthAndPendingPairs(): void
    {
        $detect = $this->createMock(DetectSourceItemsOversell::class);
        $detect->expects(self::never())->method('execute');

        $deferred = new DeferredOversellCheck($detect);
        $deferred->begin();
        $deferred->collect([['source_code' => 'slr_a', 'sku' => 'sku-1']]);
        $deferred->_resetState();

        self::assertFalse($deferred->isDeferred());
        $deferred->end();
    }
}
