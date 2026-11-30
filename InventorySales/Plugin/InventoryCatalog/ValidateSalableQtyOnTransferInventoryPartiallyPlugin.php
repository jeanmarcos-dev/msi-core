<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventorySales\Plugin\InventoryCatalog;

use Magento\Framework\Validation\ValidationException;
use Magento\InventoryCatalog\Model\ResourceModel\TransferInventoryPartially;
use Magento\InventoryCatalogApi\Api\Data\PartialInventoryTransferItemInterface;
use Magento\InventoryReservationsApi\Model\SourceReservationsConfig;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetReservationsQuantityBySkusAndSources;
use Magento\InventorySales\Model\ResourceModel\SourceReservation\GetSourceItemDataBySkusAndSources;

/**
 * Refuse to transfer units of the origin source that open orders already reserve there.
 */
class ValidateSalableQtyOnTransferInventoryPartiallyPlugin
{
    /**
     * @param SourceReservationsConfig $sourceReservationsConfig
     * @param GetSourceItemDataBySkusAndSources $getSourceItemData
     * @param GetReservationsQuantityBySkusAndSources $getReservationsQuantity
     */
    public function __construct(
        private readonly SourceReservationsConfig $sourceReservationsConfig,
        private readonly GetSourceItemDataBySkusAndSources $getSourceItemData,
        private readonly GetReservationsQuantityBySkusAndSources $getReservationsQuantity
    ) {
    }

    /**
     * Check the transfer against the origin quantity net of its source reservations.
     *
     * @param TransferInventoryPartially $subject
     * @param PartialInventoryTransferItemInterface $transfer
     * @param string $originSourceCode
     * @param string $destinationSourceCode
     * @return void
     * @throws ValidationException
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeExecute(
        TransferInventoryPartially $subject,
        PartialInventoryTransferItemInterface $transfer,
        string $originSourceCode,
        string $destinationSourceCode
    ): void {
        if (!$this->sourceReservationsConfig->isEnabled()) {
            return;
        }

        $sku = $transfer->getSku();
        $sourceItemData = $this->getSourceItemData->execute([$sku], [$originSourceCode]);
        $reservations = $this->getReservationsQuantity->execute([$sku], [$originSourceCode]);
        $quantity = $this->extractQuantity($sourceItemData, $originSourceCode, $sku);
        $reserved = $this->extractReserved($reservations, $originSourceCode, $sku);

        if ($quantity + $reserved < $transfer->getQty()) {
            throw new ValidationException(
                __('Requested transfer amount for sku %sku is not available', ['sku' => $sku])
            );
        }
    }

    /**
     * Sum physical quantity matching the source code and SKU case-insensitively.
     *
     * @param array $sourceItemData
     * @param string $originSourceCode
     * @param string $sku
     * @return float
     */
    private function extractQuantity(array $sourceItemData, string $originSourceCode, string $sku): float
    {
        $targetSource = mb_strtolower($originSourceCode, 'UTF-8');
        $targetSku = mb_strtolower($sku, 'UTF-8');
        $quantity = 0.0;
        foreach ($sourceItemData as $sourceCode => $bySku) {
            if (mb_strtolower((string)$sourceCode, 'UTF-8') !== $targetSource) {
                continue;
            }
            foreach ($bySku as $itemSku => $data) {
                if (mb_strtolower((string)$itemSku, 'UTF-8') === $targetSku) {
                    $quantity += (float)($data['quantity'] ?? 0.0);
                }
            }
        }

        return $quantity;
    }

    /**
     * Sum reserved quantity matching the source code and SKU case-insensitively.
     *
     * @param array $reservations
     * @param string $originSourceCode
     * @param string $sku
     * @return float
     */
    private function extractReserved(array $reservations, string $originSourceCode, string $sku): float
    {
        $targetSource = mb_strtolower($originSourceCode, 'UTF-8');
        $targetSku = mb_strtolower($sku, 'UTF-8');
        $reserved = 0.0;
        foreach ($reservations as $sourceCode => $bySku) {
            if (mb_strtolower((string)$sourceCode, 'UTF-8') !== $targetSource) {
                continue;
            }
            foreach ($bySku as $itemSku => $qty) {
                if (mb_strtolower((string)$itemSku, 'UTF-8') === $targetSku) {
                    $reserved += (float)$qty;
                }
            }
        }

        return $reserved;
    }
}
