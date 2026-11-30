<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Setup\Patch\Schema;

use Magento\Framework\Setup\Patch\SchemaPatchInterface;
use Magento\InventoryCatalog\Model\ResourceModel\LegacyStockWriteTriggers;

/**
 * Drops legacy stock write triggers installed by earlier releases so detection is opt-in via CLI.
 */
class DropLegacyStockWriteTriggers implements SchemaPatchInterface
{
    /**
     * @param LegacyStockWriteTriggers $legacyStockWriteTriggers
     */
    public function __construct(
        private readonly LegacyStockWriteTriggers $legacyStockWriteTriggers
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply()
    {
        if ($this->legacyStockWriteTriggers->hasAnyInstalled()) {
            $this->legacyStockWriteTriggers->remove();
        }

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
            RecreateLegacyStockWriteTriggers::class,
        ];
    }
}
