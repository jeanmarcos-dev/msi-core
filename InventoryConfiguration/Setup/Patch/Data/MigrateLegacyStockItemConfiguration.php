<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryConfiguration\Setup\Patch\Data;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\InventoryCatalogApi\Api\DefaultStockProviderInterface;
use Magento\InventoryConfiguration\Model\ResourceModel\StockItemConfiguration;

/**
 * Seed inventory_stock_item_configuration from the legacy per-product stock item rows.
 */
class MigrateLegacyStockItemConfiguration implements DataPatchInterface
{
    private const BATCH_SIZE = 5000;

    /**
     * @var ModuleDataSetupInterface
     */
    private $moduleDataSetup;

    /**
     * @var DefaultStockProviderInterface
     */
    private $defaultStockProvider;

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     * @param DefaultStockProviderInterface $defaultStockProvider
     */
    public function __construct(
        ModuleDataSetupInterface $moduleDataSetup,
        DefaultStockProviderInterface $defaultStockProvider
    ) {
        $this->moduleDataSetup = $moduleDataSetup;
        $this->defaultStockProvider = $defaultStockProvider;
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        $connection = $this->moduleDataSetup->getConnection();
        $legacyTable = $this->moduleDataSetup->getTable('cataloginventory_stock_item');
        $productTable = $this->moduleDataSetup->getTable('catalog_product_entity');
        $targetTable = $this->moduleDataSetup->getTable(StockItemConfiguration::TABLE_NAME);
        $defaultStockId = $this->defaultStockProvider->getId();

        $columns = ['product.sku'];
        foreach (StockItemConfiguration::FIELDS as $field) {
            $columns[] = 'legacy.' . $field;
        }
        $targetColumns = array_merge([StockItemConfiguration::SKU], StockItemConfiguration::FIELDS);

        $lastItemId = 0;
        while (true) {
            $batchIdsSelect = $connection->select()
                ->from(['legacy' => $legacyTable], ['item_id'])
                ->where('legacy.stock_id = ?', $defaultStockId)
                ->where('legacy.website_id = ?', 0)
                ->where('legacy.item_id > ?', $lastItemId)
                ->order('legacy.item_id ASC')
                ->limit(self::BATCH_SIZE);
            $itemIds = $connection->fetchCol($batchIdsSelect);
            if ($itemIds === []) {
                break;
            }

            $minItemId = (int)$itemIds[0];
            $maxItemId = (int)end($itemIds);
            $lastItemId = $maxItemId;

            $select = $connection->select()
                ->from(['legacy' => $legacyTable], $columns)
                ->join(
                    ['product' => $productTable],
                    'product.entity_id = legacy.product_id',
                    []
                )
                ->where('legacy.stock_id = ?', $defaultStockId)
                ->where('legacy.website_id = ?', 0)
                ->where('legacy.item_id >= ?', $minItemId)
                ->where('legacy.item_id <= ?', $maxItemId)
                ->where('product.sku IS NOT NULL')
                ->where('product.sku != ?', '');

            $connection->query(
                $connection->insertFromSelect(
                    $select,
                    $targetTable,
                    $targetColumns,
                    AdapterInterface::INSERT_ON_DUPLICATE
                )
            );
        }

        return $this;
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }
}
