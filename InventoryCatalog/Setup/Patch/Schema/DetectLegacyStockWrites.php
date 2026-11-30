<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Setup\Patch\Schema;

use Magento\Framework\Setup\Patch\SchemaPatchInterface;

/**
 * Legacy stock write detection is opt-in via bin/magento inventory:legacy-stock:writes --enable.
 */
class DetectLegacyStockWrites implements SchemaPatchInterface
{
    /**
     * @inheritdoc
     */
    public function apply()
    {
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getAliases()
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public static function getDependencies()
    {
        return [
            ReplaceLegacyStockStatusViewWithIndexTable::class,
        ];
    }
}
