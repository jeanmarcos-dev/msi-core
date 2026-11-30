<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Indexer\Stock;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;

/**
 * Build the aggregated reservation quantity select for a stock, optionally filtered by SKUs.
 */
class GetReservationsSelect
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param SourceReservationsConfig $sourceReservationsConfig
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly SourceReservationsConfig $sourceReservationsConfig
    ) {
    }

    /**
     * Return a select yielding (sku, reservation_qty) for the given stock.
     *
     * @param int $stockId
     * @param string[] $skuList
     * @return Select
     */
    public function execute(int $stockId, array $skuList = []): Select
    {
        return $this->sourceReservationsConfig->isEnabled()
            ? $this->getSourceAggregatedSelect($stockId, $skuList)
            : $this->getStockScopedSelect($stockId, $skuList);
    }

    /**
     * Build the legacy select aggregating reservations by stock id.
     *
     * @param int $stockId
     * @param string[] $skuList
     * @return Select
     */
    private function getStockScopedSelect(int $stockId, array $skuList): Select
    {
        $connection = $this->resourceConnection->getConnection();
        $reservationsData = $connection->select();
        $reservationsData->from(
            ['reservations' => $this->resourceConnection->getTableName('inventory_reservation')],
            [
                'sku',
                'reservation_qty' => 'SUM(reservations.quantity)'
            ]
        );
        $reservationsData->where('stock_id = ?', $stockId);
        if ($skuList !== []) {
            $reservationsData->where('sku IN (?)', $skuList);
        }
        $reservationsData->group(['sku', 'stock_id']);

        return $reservationsData;
    }

    /**
     * Build the select combining stock-scoped rows and rows of the sources linked to the stock.
     *
     * @param int $stockId
     * @param string[] $skuList
     * @return Select
     */
    private function getSourceAggregatedSelect(int $stockId, array $skuList): Select
    {
        $connection = $this->resourceConnection->getConnection();
        $reservationTable = $this->resourceConnection->getTableName('inventory_reservation');

        $stockScopedSelect = $connection->select()
            ->from($reservationTable, ['sku', 'quantity'])
            ->where('stock_id = ?', $stockId)
            ->where('source_code IS NULL');

        $sourceScopedSelect = $connection->select()
            ->from(
                ['reservation' => $reservationTable],
                ['sku', 'quantity']
            )
            ->joinInner(
                ['stock_source_link' => $this->resourceConnection->getTableName('inventory_source_stock_link')],
                'stock_source_link.source_code = reservation.source_code',
                []
            )
            ->where('stock_source_link.stock_id = ?', $stockId);

        if ($skuList !== []) {
            $stockScopedSelect->where('sku IN (?)', $skuList);
            $sourceScopedSelect->where('reservation.sku IN (?)', $skuList);
        }

        $unionSelect = $connection->select()->union(
            [$stockScopedSelect, $sourceScopedSelect],
            Select::SQL_UNION_ALL
        );

        return $connection->select()
            ->from(
                ['reservation_rows' => $unionSelect],
                [
                    'sku',
                    'reservation_qty' => 'SUM(reservation_rows.quantity)'
                ]
            )
            ->group('sku');
    }
}
