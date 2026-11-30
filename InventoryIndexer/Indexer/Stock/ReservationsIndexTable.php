<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Indexer\Stock;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Select;

class ReservationsIndexTable
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var array<int, bool>
     */
    private array $createdTables = [];

    /**
     * @param ResourceConnection $resourceConnection
     * @param GetReservationsSelect $getReservationsSelect
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        private readonly GetReservationsSelect $getReservationsSelect
    ) {
        $this->resourceConnection = $resourceConnection;
    }

    /**
     * Create temporary index table
     *
     * @param int $stockId
     * @throws \Zend_Db_Exception
     */
    public function createTable(int $stockId): void
    {
        $connection = $this->resourceConnection->getConnection();
        $reservationsTableName = $this->getTableName($stockId);
        $table = $connection->newTable($reservationsTableName);
        $table->addColumn(
            'sku',
            Table::TYPE_TEXT,
            64,
            [
                Table::OPTION_PRIMARY => true,
                Table::OPTION_NULLABLE => false,
            ],
            'Sku'
        );
        $table->addColumn(
            'reservation_qty',
            Table::TYPE_DECIMAL,
            null,
            [
                Table::OPTION_UNSIGNED => false,
                Table::OPTION_NULLABLE => false,
                Table::OPTION_DEFAULT => 0,
                Table::OPTION_PRECISION => 10,
                Table::OPTION_SCALE => 4,
            ],
            'Reservation Qty'
        );
        $table->addIndex(
            'index_sku_qty',
            ['sku'],
            ['type' => AdapterInterface::INDEX_TYPE_INDEX]
        );
        $connection->dropTemporaryTable($reservationsTableName);
        $connection->createTemporaryTable($table);
        $this->createdTables[$stockId] = true;
    }

    /**
     * Return temporary table name.
     *
     * @param int $stockId
     * @return string
     */
    public function getTableName(int $stockId): string
    {
        return $this->resourceConnection->getTableName('reservations_temp_for_stock_' . $stockId);
    }

    /**
     * Tell whether a temporary reservations table is currently active for the given stock.
     *
     * @param int $stockId
     * @return bool
     */
    public function isTableCreated(int $stockId): bool
    {
        return !empty($this->createdTables[$stockId]);
    }

    /**
     * Build an inline reservations aggregation select for transaction-safe joins.
     *
     * @param int $stockId
     * @param string[] $skuList
     * @return Select
     */
    public function getInlineSelect(int $stockId, array $skuList = []): Select
    {
        return $this->getReservationsSelect->execute($stockId, $skuList);
    }

    /**
     * Drop temporary index table.
     *
     * @param int $stockId
     */
    public function dropTable(int $stockId): void
    {
        unset($this->createdTables[$stockId]);
        $connection = $this->resourceConnection->getConnection();
        $connection->dropTemporaryTable($this->getTableName($stockId));
    }
}
