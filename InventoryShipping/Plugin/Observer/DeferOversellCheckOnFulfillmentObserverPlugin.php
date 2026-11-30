<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryShipping\Plugin\Observer;

use Magento\Framework\Event\Observer as EventObserver;
use Magento\Framework\Event\ObserverInterface;
use Magento\InventorySales\Model\SourceReservation\DeferredOversellCheck;

/**
 * Defer oversell detection until fulfillment source deductions and compensating reservations both complete.
 */
class DeferOversellCheckOnFulfillmentObserverPlugin
{
    /**
     * @param DeferredOversellCheck $deferredOversellCheck
     */
    public function __construct(
        private readonly DeferredOversellCheck $deferredOversellCheck
    ) {
    }

    /**
     * Defer oversell detection across observer execution.
     *
     * @param ObserverInterface $subject
     * @param callable $proceed
     * @param EventObserver $observer
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(ObserverInterface $subject, callable $proceed, EventObserver $observer): void
    {
        $this->deferredOversellCheck->begin();
        try {
            $proceed($observer);
        } finally {
            $this->deferredOversellCheck->end();
        }
    }
}
