<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Plugin\Catalog\Model\ResourceModel\Product\Collection;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\App\ResourceConnection;
use Magento\InventoryCatalog\Model\GetStockIndexTableByStoreId;
use Magento\InventoryIndexer\Indexer\IndexStructure;

/**
 * Point collection joins on cataloginventory_stock_item at the MSI index instead.
 *
 * The admin widget grids - the product pickers of reviews, url rewrites, bundle options and downloadable -
 * build their Quantity column with joinField() on the legacy table, which is no longer written. Their
 * _prepareCollection() is protected, so the collection itself is the only seam.
 */
class RedirectLegacyStockItemJoinPlugin
{
    private const LEGACY_TABLE = 'cataloginventory_stock_item';

    /**
     * Legacy column to its MSI index counterpart. Anything else has no equivalent and is left alone.
     */
    private const FIELD_MAP = [
        'qty' => IndexStructure::QUANTITY,
        'is_in_stock' => IndexStructure::IS_SALABLE,
    ];

    private const DROPPED_COLUMNS = [
        'stock_id' => true,
        'website_id' => true,
    ];

    private const INDEX_COLUMNS = [
        IndexStructure::SKU => true,
        IndexStructure::QUANTITY => true,
        IndexStructure::IS_SALABLE => true,
    ];

    /**
     * @param GetStockIndexTableByStoreId $getStockIndexTableByStoreId
     * @param ResourceConnection $resourceConnection
     * @SuppressWarnings(PHPMD.LongVariable)
     */
    public function __construct(
        private readonly GetStockIndexTableByStoreId $getStockIndexTableByStoreId,
        private readonly ResourceConnection $resourceConnection
    ) {
    }

    /**
     * Rewrite the table, column and binding of a legacy stock item join.
     *
     * @param Collection $subject
     * @param string $alias
     * @param string $table
     * @param string $field
     * @param string $bind
     * @param string|array|null $cond
     * @param string $joinType
     * @return array|null
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function beforeJoinField(
        Collection $subject,
        $alias,
        $table,
        $field,
        $bind,
        $cond = null,
        $joinType = 'inner'
    ): ?array {
        if (!$this->isLegacyStockItemTable($table) || !isset(self::FIELD_MAP[$field])) {
            return null;
        }

        $rewritten = $this->rewriteCondition($cond);
        if (!$rewritten['compatible']) {
            return null;
        }

        return [
            $alias,
            $this->getStockIndexTableByStoreId->execute((int)$subject->getStoreId()),
            self::FIELD_MAP[$field],
            IndexStructure::SKU . '=sku',
            $rewritten['cond'],
            $joinType,
        ];
    }

    /**
     * Match both unprefixed and prefixed legacy stock item table names.
     *
     * @param mixed $table
     * @return bool
     */
    private function isLegacyStockItemTable(mixed $table): bool
    {
        if (!is_string($table)) {
            return false;
        }

        return $table === self::LEGACY_TABLE
            || $table === $this->resourceConnection->getTableName(self::LEGACY_TABLE);
    }

    /**
     * Strip stock-scoping predicates and map compatible legacy columns while preserving other conditions.
     *
     * @param string|array|null $cond
     * @return array{compatible: bool, cond: string|array|null}
     */
    private function rewriteCondition(string|array|null $cond): array
    {
        if ($cond === null || $cond === '') {
            return ['compatible' => true, 'cond' => null];
        }

        if (is_array($cond)) {
            return $this->rewriteArrayCondition($cond);
        }

        return $this->rewriteStringCondition($cond);
    }

    /**
     * Rewrite an array join condition by removing stock_id/website_id and mapping compatible columns.
     *
     * @param array $cond
     * @return array{compatible: bool, cond: array|null}
     */
    private function rewriteArrayCondition(array $cond): array
    {
        $result = [];
        foreach ($cond as $column => $value) {
            if (isset(self::DROPPED_COLUMNS[$column])) {
                continue;
            }
            $mapped = self::FIELD_MAP[$column] ?? $column;
            if (!isset(self::INDEX_COLUMNS[$mapped])) {
                return ['compatible' => false, 'cond' => null];
            }
            $result[$mapped] = $value;
        }

        return ['compatible' => true, 'cond' => $result === [] ? null : $result];
    }

    /**
     * Rewrite a string join condition by stripping stock_id/website_id clauses and mapping legacy columns.
     *
     * @param string $cond
     * @return array{compatible: bool, cond: string|null}
     */
    private function rewriteStringCondition(string $cond): array
    {
        if (preg_match('/\bOR\b/i', $cond)) {
            return ['compatible' => false, 'cond' => null];
        }

        $clauses = preg_split('/\s+AND\s+/i', trim($cond)) ?: [];
        $kept = [];
        foreach ($clauses as $clause) {
            $trimmed = trim($clause);
            if ($trimmed === '' || $this->isStockScopeClause($trimmed)) {
                continue;
            }
            $mapped = $this->mapClauseColumns($trimmed);
            if ($mapped === null) {
                return ['compatible' => false, 'cond' => null];
            }
            $kept[] = $mapped;
        }

        return ['compatible' => true, 'cond' => $kept === [] ? null : implode(' AND ', $kept)];
    }

    /**
     * Detect a standalone stock_id or website_id predicate referencing the legacy table.
     *
     * @param string $clause
     * @return bool
     */
    private function isStockScopeClause(string $clause): bool
    {
        return (bool) preg_match(
            '/^\(?\s*(?:\{\{table\}\}\.)?`?(?:stock_id|website_id)`?\s*=\s*[\'"]?\d+[\'"]?\s*\)?$/i',
            $clause
        );
    }

    /**
     * Map legacy {{table}} column references to index columns, or return null if incompatible.
     *
     * @param string $clause
     * @return string|null
     */
    private function mapClauseColumns(string $clause): ?string
    {
        $compatible = true;
        $mapped = preg_replace_callback(
            '/\{\{table\}\}\.`?([a-zA-Z0-9_]+)`?/',
            static function (array $matches) use (&$compatible): string {
                $col = $matches[1];
                $target = self::FIELD_MAP[$col] ?? $col;
                if (!isset(self::INDEX_COLUMNS[$target])) {
                    $compatible = false;
                    return $matches[0];
                }

                return '{{table}}.' . $target;
            },
            $clause
        );

        return $compatible ? $mapped : null;
    }
}
