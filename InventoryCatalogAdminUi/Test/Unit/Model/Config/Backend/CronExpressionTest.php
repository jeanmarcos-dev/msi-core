<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalogAdminUi\Test\Unit\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\InventoryCatalogAdminUi\Model\Config\Backend\CronExpression;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CronExpressionTest extends TestCase
{
    #[DataProvider('validExpressionsProvider')]
    public function testAcceptsValidCronExpressions(string $input, string $expected): void
    {
        $model = $this->createModel($input);
        $model->beforeSave();

        self::assertSame($expected, $model->getValue());
    }

    #[DataProvider('invalidExpressionsProvider')]
    public function testRejectsInvalidCronExpressions(string $input): void
    {
        $model = $this->createModel($input);

        $this->expectException(LocalizedException::class);
        $model->beforeSave();
    }

    public static function validExpressionsProvider(): array
    {
        return [
            'every 5 minutes' => ['*/5 * * * *', '*/5 * * * *'],
            'trimmed' => ['  0 3 * * 1-5  ', '0 3 * * 1-5'],
            'lists and steps' => ['0,15,30,45 8-18/2 1-15 jan-dec mon-fri', '0,15,30,45 8-18/2 1-15 jan-dec mon-fri'],
            'sunday as 7' => ['0 0 * * 7', '0 0 * * 7'],
        ];
    }

    public static function invalidExpressionsProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
            'words' => ['not a valid cron'],
            'too few fields' => ['* * * *'],
            'too many fields' => ['* * * * * *'],
            'minute out of range' => ['60 * * * *'],
            'hour out of range' => ['0 24 * * *'],
            'zero step' => ['*/0 * * * *'],
            'reversed range' => ['10-5 * * * *'],
        ];
    }

    private function createModel(string $value): CronExpression
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(ManagerInterface::class));

        $model = new CronExpression(
            $context,
            $this->createMock(Registry::class),
            $this->createMock(ScopeConfigInterface::class),
            $this->createMock(TypeListInterface::class)
        );
        $model->setValue($value);

        return $model;
    }
}
