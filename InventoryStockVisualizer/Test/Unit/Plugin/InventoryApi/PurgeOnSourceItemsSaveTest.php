<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Test\Unit\Plugin\InventoryApi;

use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryApi\Api\SourceItemsSaveInterface;
use Magento\InventoryStockVisualizer\Model\Cache\DispatchPurge;
use Magento\InventoryStockVisualizer\Model\Cache\GetEnabledStoreIds;
use Magento\InventoryStockVisualizer\Model\Cache\ResolveSkusToPurge;
use Magento\InventoryStockVisualizer\Model\Cache\SnapshotSourceItemQty;
use Magento\InventoryStockVisualizer\Model\Cache\SourceItemDeltaBuilder;
use Magento\InventoryStockVisualizer\Plugin\InventoryApi\PurgeOnSourceItemsSave;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @see PurgeOnSourceItemsSave
 */
class PurgeOnSourceItemsSaveTest extends TestCase
{
    /**
     * @var GetEnabledStoreIds|MockObject
     */
    private $enabledStores;

    /**
     * @var SnapshotSourceItemQty|MockObject
     */
    private $snapshot;

    /**
     * @var SourceItemDeltaBuilder|MockObject
     */
    private $deltaBuilder;

    /**
     * @var ResolveSkusToPurge|MockObject
     */
    private $resolveSkusToPurge;

    /**
     * @var DispatchPurge|MockObject
     */
    private $dispatchPurge;

    /**
     * @var SourceItemsSaveInterface|MockObject
     */
    private $subject;

    /**
     * @var PurgeOnSourceItemsSave
     */
    private $plugin;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->enabledStores = $this->createMock(GetEnabledStoreIds::class);
        $this->snapshot = $this->createMock(SnapshotSourceItemQty::class);
        $this->deltaBuilder = $this->createMock(SourceItemDeltaBuilder::class);
        $this->resolveSkusToPurge = $this->createMock(ResolveSkusToPurge::class);
        $this->dispatchPurge = $this->createMock(DispatchPurge::class);
        $this->subject = $this->createMock(SourceItemsSaveInterface::class);

        $this->plugin = new PurgeOnSourceItemsSave(
            $this->enabledStores,
            $this->snapshot,
            $this->deltaBuilder,
            $this->resolveSkusToPurge,
            $this->dispatchPurge,
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * The snapshot feeds the delta builder and resolved SKUs are dispatched.
     *
     * @return void
     */
    public function testSnapshotsBeforeAndDispatchesAfter(): void
    {
        $items = [$this->createMock(SourceItemInterface::class)];
        $snapshot = ['SKU-1|slr_a' => 5.0];
        $deltas = [10 => ['SKU-1' => ['total' => -2.0, 'bySource' => ['slr_a' => -2.0]]]];

        $this->enabledStores->method('execute')->willReturn([1]);
        $this->snapshot->expects($this->once())->method('execute')->with($items)->willReturn($snapshot);
        $this->deltaBuilder->expects($this->once())->method('build')->with($items, $snapshot)->willReturn($deltas);
        $this->resolveSkusToPurge->expects($this->once())->method('execute')->with($deltas)->willReturn(['SKU-1']);
        $this->dispatchPurge->expects($this->once())->method('execute')->with(['SKU-1']);

        $this->plugin->aroundExecute($this->subject, static fn (array $saved) => null, $items);
    }

    public function testAPanelEnabledOnlyOnAStoreViewStillPurges(): void
    {
        $items = [$this->createMock(SourceItemInterface::class)];
        $deltas = [10 => ['SKU-1' => ['total' => -2.0, 'bySource' => ['slr_a' => -2.0]]]];
        $this->enabledStores->method('execute')->willReturn([2]);
        $this->snapshot->expects($this->once())->method('execute')->willReturn(['SKU-1|slr_a' => 5.0]);
        $this->deltaBuilder->method('build')->willReturn($deltas);
        $this->resolveSkusToPurge->method('execute')->willReturn(['SKU-1']);
        $this->dispatchPurge->expects($this->once())->method('execute')->with(['SKU-1']);

        $this->plugin->aroundExecute($this->subject, static fn (array $saved) => null, $items);
    }

    /**
     * When disabled nothing is snapshotted or dispatched.
     *
     * @return void
     */
    public function testDisabledDoesNothing(): void
    {
        $items = [$this->createMock(SourceItemInterface::class)];
        $this->enabledStores->method('execute')->willReturn([]);
        $this->snapshot->expects($this->never())->method('execute');
        $this->deltaBuilder->expects($this->never())->method('build');
        $this->dispatchPurge->expects($this->never())->method('execute');

        $this->plugin->aroundExecute($this->subject, static fn (array $saved) => null, $items);
    }

    /**
     * No resolved SKUs means no dispatch.
     *
     * @return void
     */
    public function testNoDeltasDoesNotDispatch(): void
    {
        $items = [$this->createMock(SourceItemInterface::class)];
        $this->enabledStores->method('execute')->willReturn([1]);
        $this->snapshot->method('execute')->willReturn([]);
        $this->deltaBuilder->method('build')->willReturn([]);
        $this->resolveSkusToPurge->expects($this->never())->method('execute');
        $this->dispatchPurge->expects($this->never())->method('execute');

        $this->plugin->aroundExecute($this->subject, static fn (array $saved) => null, $items);
    }

    public function testExceptionDuringProceedDoesNotLeakStateToNextCall(): void
    {
        $items = [$this->createMock(SourceItemInterface::class)];
        $this->enabledStores->method('execute')->willReturn([1]);
        $this->snapshot->method('execute')
            ->willReturnOnConsecutiveCalls(['SKU-1|slr_a' => 99.0], ['SKU-2|slr_a' => 5.0]);
        $this->deltaBuilder->expects($this->once())
            ->method('build')
            ->with($items, ['SKU-2|slr_a' => 5.0])
            ->willReturn([]);

        $caught = $this->runFailingSave($items);
        $this->assertSame('save failed', $caught);

        $this->plugin->aroundExecute($this->subject, static fn (array $saved) => null, $items);
    }

    private function runFailingSave(array $items): ?string
    {
        try {
            $this->plugin->aroundExecute($this->subject, [$this, 'failingProceed'], $items);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function failingProceed(): void
    {
        throw new \RuntimeException('save failed');
    }
}
