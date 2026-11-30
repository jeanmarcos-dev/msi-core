<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Plugin\CatalogInventory\Api\StockItemRepository;

use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\CatalogInventory\Api\StockItemRepositoryInterface;
use Magento\CatalogInventory\Model\Spi\StockRegistryProviderInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * Serve a stock item read by id from MSI.
 *
 * cataloginventory_stock_item is frozen, so loading a stock item out of it finds nothing. The registry
 * provider keys the items it builds by product id, which is what this repository is asked for.
 */
class AdaptGetStockItemPlugin
{
    private const LEGACY_TABLE = 'cataloginventory_stock_item';

    /**
     * @param StockRegistryProviderInterface $stockRegistryProvider
     * @param StockConfigurationInterface $stockConfiguration
     * @param ResourceConnection $resourceConnection
     */
    public function __construct(
        private readonly StockRegistryProviderInterface $stockRegistryProvider,
        private readonly StockConfigurationInterface $stockConfiguration,
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Answer from MSI, falling back to the original so its own not found error is the one raised.
     *
     * @param StockItemRepositoryInterface $subject
     * @param callable $proceed
     * @param int $stockItemId
     * @return StockItemInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundGet(
        StockItemRepositoryInterface $subject,
        callable $proceed,
        $stockItemId
    ): StockItemInterface {
        $productId = $this->resolveProductId((int) $stockItemId);
        $stockItem = $this->stockRegistryProvider->getStockItem(
            $productId,
            $this->stockConfiguration->getDefaultScopeId()
        );

        return $stockItem->getItemId() ? $stockItem : $proceed($stockItemId);
    }

    /**
     * Resolve legacy stock item_id to its product_id when a legacy row exists, else fall back to the id itself.
     *
     * @param int $stockItemId
     * @return int
     */
    private function resolveProductId(int $stockItemId): int
    {
        if ($stockItemId <= 0) {
            return $stockItemId;
        }

        $connection = $this->resourceConnection->getConnection();
        $tableName = $this->resourceConnection->getTableName(self::LEGACY_TABLE);
        if (!$connection->isTableExists($tableName)) {
            return $stockItemId;
        }

        $select = $connection->select()
            ->from($tableName, ['product_id'])
            ->where('item_id = ?', $stockItemId)
            ->limit(1);
        $productId = $connection->fetchOne($select);

        return $productId !== false ? (int) $productId : $stockItemId;
    }
}
