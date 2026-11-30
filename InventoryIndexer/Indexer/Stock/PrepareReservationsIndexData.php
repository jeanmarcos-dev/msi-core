<?php
/**
 * Copyright 2021 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\InventoryIndexer\Indexer\Stock;

use Magento\Framework\App\ResourceConnection;

class PrepareReservationsIndexData
{
    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var ReservationsIndexTable
     */
    private $reservationsIndexTable;

    /**
     * @param ResourceConnection $resourceConnection
     * @param ReservationsIndexTable $reservationsIndexTable
     * @param GetReservationsSelect $getReservationsSelect
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        ReservationsIndexTable $reservationsIndexTable,
        private readonly GetReservationsSelect $getReservationsSelect
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->reservationsIndexTable = $reservationsIndexTable;
    }

    /**
     * Prepare reservation index data.
     *
     * @param int $stockId
     * @return void
     */
    public function execute(int $stockId): void
    {
        $connection = $this->resourceConnection->getConnection();
        $reservationsData = $this->getReservationsSelect->execute($stockId);

        $insertFromSelect = $connection->insertFromSelect(
            $reservationsData,
            $this->reservationsIndexTable->getTableName($stockId)
        );
        $connection->query($insertFromSelect);
    }
}
