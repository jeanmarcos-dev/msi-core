<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryAdjustment\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\InventoryAdjustment\Model\ResourceModel\GetAdjustmentDrift;
use PHPUnit\Framework\TestCase;

class GetAdjustmentDriftTest extends TestCase
{
    public function testIncludesUnrecordedNonZeroSourceItemsInUnionQuery(): void
    {
        $lastAdjustments = $this->createSelectMock();
        $withHistory = $this->createSelectMock();
        $historyExists = $this->createSelectMock('SELECT adjustment_id FROM history');
        $withoutHistory = $this->createSelectMock();
        $union = $this->createSelectMock();

        $withoutHistory->expects(self::exactly(2))
            ->method('where')
            ->willReturnSelf();

        $union->expects(self::once())
            ->method('union')
            ->with([$withHistory, $withoutHistory], Select::SQL_UNION_ALL)
            ->willReturnSelf();
        $union->expects(self::once())
            ->method('order')
            ->with(['source_code', 'sku'])
            ->willReturnSelf();
        $union->expects(self::once())
            ->method('limit')
            ->with(25)
            ->willReturnSelf();

        $expected = [
            [
                'source_code' => 'src_a',
                'sku' => 'SKU-1',
                'quantity_after' => '0.0000',
                'quantity' => '42.0000',
            ],
        ];

        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::exactly(5))
            ->method('select')
            ->willReturnOnConsecutiveCalls(
                $lastAdjustments,
                $withHistory,
                $historyExists,
                $withoutHistory,
                $union
            );
        $connection->expects(self::once())
            ->method('fetchAll')
            ->with($union)
            ->willReturn($expected);

        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);

        $result = (new GetAdjustmentDrift($resourceConnection))->execute(25);

        self::assertSame($expected, $result);
    }

    private function createSelectMock(string $asString = ''): Select
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('join')->willReturnSelf();
        $select->method('joinLeft')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('group')->willReturnSelf();
        $select->method('__toString')->willReturn($asString);

        return $select;
    }
}
