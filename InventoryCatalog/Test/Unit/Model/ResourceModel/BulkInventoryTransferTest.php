<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalog\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\InventoryApi\Api\Data\SourceItemInterface;
use Magento\InventoryCatalog\Model\ResourceModel\BulkInventoryTransfer;
use Magento\InventoryCatalogApi\Model\GetProductTypesBySkusInterface;
use Magento\InventoryConfigurationApi\Model\IsSourceItemManagementAllowedForProductTypeInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class BulkInventoryTransferTest extends TestCase
{
    public function testNumericSkuIsPassedAsStringToClearSource(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturnOnConsecutiveCalls(
            [SourceItemInterface::QUANTITY => 5.0, SourceItemInterface::STATUS => 1],
            false
        );
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('insert');
        $connection->expects(self::once())
            ->method('delete')
            ->with(
                'inventory_source_item',
                self::callback(static function (array $where): bool {
                    $skus = $where[SourceItemInterface::SKU . ' IN(?)'] ?? null;

                    return is_array($skus)
                        && count($skus) === 1
                        && $skus[0] === '83491857';
                })
            );
        $connection->expects(self::once())->method('commit');
        $connection->expects(self::never())->method('rollBack');

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);

        $getProductTypes = $this->createMock(GetProductTypesBySkusInterface::class);
        $getProductTypes->method('execute')->with(['83491857'])->willReturn(['83491857' => 'simple']);

        $isAllowed = $this->createMock(IsSourceItemManagementAllowedForProductTypeInterface::class);
        $isAllowed->method('execute')->with('simple')->willReturn(true);

        $transfer = new BulkInventoryTransfer($resourceConnection, $getProductTypes, $isAllowed);
        $transfer->execute(['83491857'], 'origin', 'destination', true);
    }

    public function testRollsBackTransactionWhenTransferFails(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchRow')->willReturnOnConsecutiveCalls(
            [SourceItemInterface::QUANTITY => 5.0, SourceItemInterface::STATUS => 1],
            false
        );
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('insert')->willThrowException(new RuntimeException('lock timeout'));
        $connection->expects(self::never())->method('commit');
        $connection->expects(self::once())->method('rollBack');

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);

        $getProductTypes = $this->createMock(GetProductTypesBySkusInterface::class);
        $getProductTypes->method('execute')->with(['SKU-1'])->willReturn(['SKU-1' => 'simple']);

        $isAllowed = $this->createMock(IsSourceItemManagementAllowedForProductTypeInterface::class);
        $isAllowed->method('execute')->with('simple')->willReturn(true);

        $transfer = new BulkInventoryTransfer($resourceConnection, $getProductTypes, $isAllowed);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('lock timeout');

        $transfer->execute(['SKU-1'], 'origin', 'destination', true);
    }
}
