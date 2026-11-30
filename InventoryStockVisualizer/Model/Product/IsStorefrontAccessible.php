<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Model\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\ConfigurableProduct\Model\ResourceModel\Product\Type\Configurable;
use Magento\Framework\Exception\LocalizedException;
use Magento\InventoryStockVisualizer\Model\Config;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Verify that a product is enabled, assigned to the current website, and visible on the storefront.
 */
class IsStorefrontAccessible
{
    /**
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     * @param Configurable $configurableResource
     * @param Config $config
     */
    public function __construct(
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly Configurable $configurableResource,
        private readonly Config $config
    ) {
    }

    /**
     * Check whether the given SKU is publicly accessible in the current store context.
     *
     * @param string $sku
     * @param bool $allowConfigurableChild
     * @return bool
     */
    public function execute(string $sku, bool $allowConfigurableChild = false): bool
    {
        if ($sku === '') {
            return false;
        }

        try {
            $store = $this->storeManager->getStore();
            $storeId = (int) $store->getId();
            $websiteId = (int) $store->getWebsiteId();
            $product = $this->productRepository->get($sku, false, $storeId);
        } catch (LocalizedException $e) {
            return false;
        }

        if (!$this->isEnabledInWebsite($product, $websiteId)) {
            return false;
        }

        if ($this->isIndividuallyVisible($product)) {
            return true;
        }

        if (!$allowConfigurableChild || $this->config->getConfigurableMode() !== Config::COMPOSITE_MODE_VARIANT) {
            return false;
        }

        return $this->hasAccessibleConfigurableParent((int) $product->getId(), $storeId, $websiteId);
    }

    /**
     * Check whether a product is enabled and assigned to the given website.
     *
     * @param ProductInterface $product
     * @param int $websiteId
     * @return bool
     */
    private function isEnabledInWebsite(ProductInterface $product, int $websiteId): bool
    {
        if ((int) $product->getStatus() !== Status::STATUS_ENABLED) {
            return false;
        }

        $websiteIds = method_exists($product, 'getWebsiteIds')
            ? array_map('intval', (array) $product->getWebsiteIds())
            : [];

        return in_array($websiteId, $websiteIds, true);
    }

    /**
     * Check whether a product is individually visible in catalog or search.
     *
     * @param ProductInterface $product
     * @return bool
     */
    private function isIndividuallyVisible(ProductInterface $product): bool
    {
        return (int) $product->getVisibility() !== Visibility::VISIBILITY_NOT_VISIBLE;
    }

    /**
     * Check whether the child product belongs to at least one accessible configurable parent.
     *
     * @param int $childProductId
     * @param int $storeId
     * @param int $websiteId
     * @return bool
     */
    private function hasAccessibleConfigurableParent(int $childProductId, int $storeId, int $websiteId): bool
    {
        if ($childProductId <= 0) {
            return false;
        }

        $parentIds = $this->configurableResource->getParentIdsByChild($childProductId);
        foreach ($parentIds as $parentId) {
            try {
                $parent = $this->productRepository->getById((int) $parentId, false, $storeId);
            } catch (LocalizedException $e) {
                continue;
            }
            if ($this->isEnabledInWebsite($parent, $websiteId) && $this->isIndividuallyVisible($parent)) {
                return true;
            }
        }

        return false;
    }
}
