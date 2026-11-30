<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryStockVisualizer\Controller\Product;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\InventoryCatalog\Model\GetStockIdForCurrentWebsite;
use Magento\InventoryStockVisualizer\Controller\FragmentResponder;
use Magento\InventoryStockVisualizer\Model\Availability\BundleMaxResult;
use Magento\InventoryStockVisualizer\Model\Availability\GetBundleMaxSellable;
use Magento\InventoryStockVisualizer\Model\Config;
use Magento\InventoryStockVisualizer\Model\DisplayConfig;
use Magento\InventoryStockVisualizer\Model\LevelResolver;
use Magento\InventoryStockVisualizer\Model\Product\IsStorefrontAccessible;
use Magento\InventoryStockVisualizer\Model\ResolveDisplayConfig;

/**
 * Return how many bundles can be sold for the customer's current selection.
 *
 * The answer depends only on the SKU, the selection and the website stock, so identical
 * selections share a cacheable fragment tagged with the chosen children's purge tags: any
 * stock change on a chosen child invalidates exactly the selections that include it.
 */
class BundleMax implements HttpGetActionInterface
{
    private const MAX_SELECTION_QTY = 10000.0;

    /**
     * @param RequestInterface $request
     * @param Config $config
     * @param GetStockIdForCurrentWebsite $getStockIdForCurrentWebsite
     * @param GetBundleMaxSellable $getBundleMaxSellable
     * @param LevelResolver $levelResolver
     * @param ResolveDisplayConfig $resolveDisplayConfig
     * @param FragmentResponder $responder
     * @param IsStorefrontAccessible $isStorefrontAccessible
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly Config $config,
        private readonly GetStockIdForCurrentWebsite $getStockIdForCurrentWebsite,
        private readonly GetBundleMaxSellable $getBundleMaxSellable,
        private readonly LevelResolver $levelResolver,
        private readonly ResolveDisplayConfig $resolveDisplayConfig,
        private readonly FragmentResponder $responder,
        private readonly IsStorefrontAccessible $isStorefrontAccessible
    ) {
    }

    /**
     * Resolve the sellable-bundle count for the posted selection and emit it as JSON.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->responder->create();
        $sku = (string) $this->request->getParam('sku');
        $selections = $this->parseSelections($this->request->getParam('selections'));

        if (!$this->isRequestAllowed($sku, $selections)) {
            return $this->responder->uncacheable($result, null);
        }

        try {
            $stockId = $this->getStockIdForCurrentWebsite->execute();
            $displayConfig = $this->resolveDisplayConfig->forSku($sku);
            $bundleMax = $this->getBundleMaxSellable->execute(
                $sku,
                $selections,
                $stockId,
                $displayConfig->isLevel()
            );
        } catch (\Throwable $e) {
            return $this->responder->uncacheable($result, null);
        }

        $payload = $this->payload($displayConfig, $bundleMax->getMax());
        if (!$this->isCacheableResponse($bundleMax)) {
            return $this->responder->uncacheable($result, $payload);
        }

        return $this->responder->cacheable(
            $result,
            [...$this->responder->resolveProductIds([$sku]), ...$bundleMax->getProductIds()],
            $payload
        );
    }

    /**
     * Whether the endpoint is enabled for bundle max mode and the requested SKU/selections are valid.
     *
     * @param string $sku
     * @param array|null $selections
     * @return bool
     */
    private function isRequestAllowed(string $sku, ?array $selections): bool
    {
        return $this->config->isEnabled()
            && $this->config->getBundleMode() === Config::COMPOSITE_MODE_MAX
            && $sku !== ''
            && $selections !== null
            && $this->isStorefrontAccessible->execute($sku, false);
    }

    /**
     * Whether the resolved bundle-max fragment may be stored in shared caches.
     *
     * @param BundleMaxResult $bundleMax
     * @return bool
     */
    private function isCacheableResponse(BundleMaxResult $bundleMax): bool
    {
        return $bundleMax->getMax() !== null
            && $bundleMax->getProductIds() !== []
            && $bundleMax->isCacheable()
            && $this->responder->hasValidConfigVersion($this->request);
    }

    /**
     * Project the sellable count for the client.
     *
     * The exact count in quantity display, or a coarse level (never the number) in level display.
     *
     * @param DisplayConfig $displayConfig
     * @param int|null $max
     * @return array<string, mixed>|null
     */
    private function payload(DisplayConfig $displayConfig, ?int $max): ?array
    {
        if ($max === null) {
            return null;
        }
        if ($displayConfig->isLevel()) {
            return [
                'level' => $this->levelResolver->resolve((float) $max, $displayConfig),
                'salable' => $max > 0,
            ];
        }

        return ['max' => $max];
    }

    /**
     * Parse and validate the chosen selections (selection id => customer qty) from the request.
     *
     * Returns null when the parameter is malformed or carries invalid keys or quantities.
     *
     * @param mixed $raw
     * @return array<int, float>|null
     */
    private function parseSelections($raw): ?array
    {
        $decoded = $this->decodeRawSelections($raw);
        if ($decoded === null) {
            return null;
        }

        $validated = [];
        foreach ($decoded as $key => $value) {
            $selectionId = $this->parseSelectionId($key);
            $qty = $this->parseSelectionQty($value);
            if ($selectionId === null || $qty === null) {
                return null;
            }
            $validated[$selectionId] = $qty;
        }

        return $validated;
    }

    /**
     * Decode the raw selections parameter into an array, or null if invalid.
     *
     * @param mixed $raw
     * @return array|null
     */
    private function decodeRawSelections($raw): ?array
    {
        if ($raw === null || $raw === '') {
            return [];
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);

            return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : null;
        }

        return is_array($raw) ? $raw : null;
    }

    /**
     * Parse a positive integer selection id, or null if invalid.
     *
     * @param int|string $key
     * @return int|null
     */
    private function parseSelectionId($key): ?int
    {
        if (is_int($key)) {
            return $key > 0 ? $key : null;
        }
        if (is_string($key) && ctype_digit($key)) {
            $selectionId = (int) $key;

            return $selectionId > 0 ? $selectionId : null;
        }

        return null;
    }

    /**
     * Parse a finite positive selection quantity within bounds, or null if invalid.
     *
     * @param mixed $value
     * @return float|null
     */
    private function parseSelectionQty($value): ?float
    {
        if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
            return null;
        }
        $qty = (float) $value;

        return is_finite($qty) && $qty > 0.0 && $qty <= self::MAX_SELECTION_QTY ? $qty : null;
    }
}
