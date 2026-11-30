<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryLowQuantityNotification\Plugin\InventoryLowQuantityNotificationApi;

use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;
use Magento\InventoryConfiguration\Model\ResourceModel\StockItemConfiguration as StockItemConfigurationResource;
use Magento\InventoryConfiguration\Model\StockItemConfiguration\CacheStorage;
use Magento\InventoryLowQuantityNotificationApi\Api\Data\SourceItemConfigurationInterface;
use Magento\InventoryLowQuantityNotificationApi\Api\SourceItemConfigurationsSaveInterface;

class UpdateStockItemConfigurationAtSourceItemConfigurationSavePlugin
{
    /**
     * @param IsSingleSourceModeInterface $isSingleSourceMode
     * @param DefaultSourceProviderInterface $defaultSourceProvider
     * @param StockItemConfigurationResource $stockItemConfigurationResource
     * @param CacheStorage $cacheStorage
     */
    public function __construct(
        private readonly IsSingleSourceModeInterface $isSingleSourceMode,
        private readonly DefaultSourceProviderInterface $defaultSourceProvider,
        private readonly StockItemConfigurationResource $stockItemConfigurationResource,
        private readonly CacheStorage $cacheStorage
    ) {
    }

    /**
     * Mirror the default source notification threshold into the stock item configuration.
     *
     * @param SourceItemConfigurationsSaveInterface $subject
     * @param void $result
     * @param SourceItemConfigurationInterface[] $sourceItemConfigurations
     * @return void
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(
        SourceItemConfigurationsSaveInterface $subject,
        $result,
        array $sourceItemConfigurations
    ): void {
        if ($this->isSingleSourceMode->execute()) {
            return;
        }

        $defaultSourceCode = $this->defaultSourceProvider->getCode();
        $rows = [];
        $skus = [];
        foreach ($sourceItemConfigurations as $sourceItemConfiguration) {
            if ($sourceItemConfiguration->getSourceCode() !== $defaultSourceCode) {
                continue;
            }

            $sku = (string)$sourceItemConfiguration->getSku();
            $notifyStockQty = $sourceItemConfiguration->getNotifyStockQty();
            $rows[] = [
                StockItemConfigurationResource::SKU => $sku,
                StockItemInterface::NOTIFY_STOCK_QTY => $notifyStockQty ?? 1,
                StockItemInterface::USE_CONFIG_NOTIFY_STOCK_QTY => $notifyStockQty === null ? 1 : 0,
            ];
            $skus[] = $sku;
        }

        if ($rows === []) {
            return;
        }

        $this->stockItemConfigurationResource->save($rows);
        foreach ($skus as $sku) {
            $this->cacheStorage->delete($sku);
        }
    }
}
