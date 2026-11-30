<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryConfigurableProduct\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\DataObject;
use Magento\Framework\EntityManager\MetadataPool;
use WeakMap;

/**
 * Answer, for any number of configurable products at once, whether a child is salable in a store.
 */
class SalableChildren
{
    /**
     * @var WeakMap
     */
    private WeakMap $answers;

    /**
     * @var string|null
     */
    private ?string $linkField = null;

    /**
     * @param GetParentIdsWithSalableChildren $getParentIds
     * @param MetadataPool $metadataPool
     */
    public function __construct(
        private readonly GetParentIdsWithSalableChildren $getParentIds,
        private readonly MetadataPool $metadataPool
    ) {
        $this->answers = new WeakMap();
    }

    /**
     * Resolve the parents that are not resolved yet for the store with a single query.
     *
     * @param ProductInterface[] $parents
     * @param int $storeId
     * @return void
     */
    public function preload(array $parents, int $storeId): void
    {
        $pending = array_values(array_filter(
            $parents,
            fn (ProductInterface $parent) => !isset($this->answers[$parent][$storeId])
        ));
        if (!$pending) {
            return;
        }

        $withChildren = array_flip($this->getParentIds->execute($pending, $storeId));
        foreach ($pending as $parent) {
            $answers = $this->answers[$parent] ?? [];
            $answers[$storeId] = isset($withChildren[$this->resolveParentLinkId($parent)]);
            $this->answers[$parent] = $answers;
        }
    }

    /**
     * Check whether the parent has a salable child in the store, resolving it as a batch of one if needed.
     *
     * @param ProductInterface $parent
     * @param int $storeId
     * @return bool
     */
    public function exist(ProductInterface $parent, int $storeId): bool
    {
        $this->preload([$parent], $storeId);

        return $this->answers[$parent][$storeId];
    }

    /**
     * Resolve the link identifier that matches catalog_product_super_link.parent_id.
     *
     * @param ProductInterface $parent
     * @return int
     */
    private function resolveParentLinkId(ProductInterface $parent): int
    {
        if ($this->linkField === null) {
            $this->linkField = $this->metadataPool->getMetadata(ProductInterface::class)->getLinkField();
        }
        if ($this->linkField !== 'entity_id' && $parent instanceof DataObject) {
            $linkValue = $parent->getData($this->linkField);
            if ($linkValue !== null) {
                return (int)$linkValue;
            }
        }

        return (int)$parent->getId();
    }
}
