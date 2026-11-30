<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Model;

/**
 * Deterministic opaque storefront key derived from an internal source code.
 */
class SourceKey
{
    /**
     * Derive a stable opaque key so internal source codes are never exposed to storefront clients.
     *
     * @param string $sourceCode
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction
    public static function forCode(string $sourceCode): string
    {
        return 's_' . substr(hash('sha256', $sourceCode), 0, 12);
    }
}
