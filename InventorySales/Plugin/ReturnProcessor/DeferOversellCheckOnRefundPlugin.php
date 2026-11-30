<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Plugin\ReturnProcessor;

use Magento\InventorySales\Model\ReturnProcessor\DeductSourceItemQuantityOnRefund;
use Magento\InventorySales\Model\SourceReservation\DeferredOversellCheck;
use Magento\InventorySalesApi\Model\ReturnProcessor\Request\ItemsToRefundInterface;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Defer oversell detection until refund deductions and compensating reservations both complete.
 */
class DeferOversellCheckOnRefundPlugin
{
    /**
     * @param DeferredOversellCheck $deferredOversellCheck
     */
    public function __construct(
        private readonly DeferredOversellCheck $deferredOversellCheck
    ) {
    }

    /**
     * Defer oversell detection across refund deduction and compensating reservation.
     *
     * @param DeductSourceItemQuantityOnRefund $subject
     * @param callable $proceed
     * @param OrderInterface $order
     * @param ItemsToRefundInterface[] $itemsToRefund
     * @param array $itemsToDeductFromSource
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundExecute(
        DeductSourceItemQuantityOnRefund $subject,
        callable $proceed,
        OrderInterface $order,
        array $itemsToRefund,
        array $itemsToDeductFromSource
    ): void {
        $this->deferredOversellCheck->begin();
        try {
            $proceed($order, $itemsToRefund, $itemsToDeductFromSource);
        } finally {
            $this->deferredOversellCheck->end();
        }
    }
}
