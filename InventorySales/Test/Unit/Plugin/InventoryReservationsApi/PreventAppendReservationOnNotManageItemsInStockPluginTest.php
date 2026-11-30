<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Test\Unit\Plugin\InventoryReservationsApi;

use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\InventoryConfigurationApi\Api\Data\StockItemConfigurationInterface;
use Magento\InventoryConfigurationApi\Api\GetStockItemConfigurationInterface;
use Magento\InventoryReservationsApi\Model\AppendReservationsInterface;
use Magento\InventoryReservationsApi\Model\ReservationInterface;
use Magento\InventorySales\Plugin\InventoryReservationsApi\PreventAppendReservationOnNotManageItemsInStockPlugin;
use PHPUnit\Framework\TestCase;

class PreventAppendReservationOnNotManageItemsInStockPluginTest extends TestCase
{
    public function testDropsNonManagedDemandButAllowsReconciliationReleases(): void
    {
        $stockConfig = $this->createMock(StockConfigurationInterface::class);
        $stockConfig->method('canSubtractQty')->willReturn(true);

        $itemConfig = $this->createMock(StockItemConfigurationInterface::class);
        $itemConfig->method('isManageStock')->willReturn(false);
        $getConfig = $this->createMock(GetStockItemConfigurationInterface::class);
        $getConfig->method('execute')->willReturn($itemConfig);

        $demand = $this->reservation(-2.0, 'order_placed');
        $reconcile = $this->reservation(2.0, 'reconciliation');
        $abandoned = $this->reservation(1.0, 'abandoned_placement');

        $appended = [];
        $plugin = new PreventAppendReservationOnNotManageItemsInStockPlugin($getConfig, $stockConfig);
        $plugin->aroundExecute(
            $this->createMock(AppendReservationsInterface::class),
            static function (array $reservations) use (&$appended): void {
                $appended = $reservations;
            },
            [$demand, $reconcile, $abandoned]
        );

        self::assertSame([$reconcile, $abandoned], $appended);
    }

    private function reservation(float $qty, string $eventType): ReservationInterface
    {
        $reservation = $this->createMock(ReservationInterface::class);
        $reservation->method('getQuantity')->willReturn($qty);
        $reservation->method('getSku')->willReturn('SKU-1');
        $reservation->method('getStockId')->willReturn(5);
        $reservation->method('getMetadata')->willReturn(json_encode(['event_type' => $eventType]));

        return $reservation;
    }
}
