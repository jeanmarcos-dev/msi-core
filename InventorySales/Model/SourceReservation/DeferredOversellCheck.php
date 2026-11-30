<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Model\SourceReservation;

use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Defer source oversell detection across a deduction and its compensating reservation.
 */
class DeferredOversellCheck implements ResetAfterRequestInterface
{
    /**
     * @var int
     */
    private int $depth = 0;

    /**
     * @var array
     */
    private array $pending = [];

    /**
     * @param DetectSourceItemsOversell $detectSourceItemsOversell
     */
    public function __construct(
        private readonly DetectSourceItemsOversell $detectSourceItemsOversell
    ) {
    }

    /**
     * Begin a deferred oversell detection scope.
     *
     * @return void
     */
    public function begin(): void
    {
        $this->depth++;
    }

    /**
     * Whether oversell detection is currently deferred.
     *
     * @return bool
     */
    public function isDeferred(): bool
    {
        return $this->depth > 0;
    }

    /**
     * Queue (source, sku) pairs to check when the outermost scope completes.
     *
     * @param array $pairs
     * @return void
     */
    public function collect(array $pairs): void
    {
        foreach ($pairs as $pair) {
            $this->pending[] = $pair;
        }
    }

    /**
     * Close the current deferred scope and run detection when the outermost scope finishes.
     *
     * @return void
     */
    public function end(): void
    {
        if ($this->depth > 0) {
            $this->depth--;
        }
        if ($this->depth === 0 && !empty($this->pending)) {
            $pairs = $this->pending;
            $this->pending = [];
            $this->detectSourceItemsOversell->execute($pairs);
        }
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->depth = 0;
        $this->pending = [];
    }
}
