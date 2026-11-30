<?php
/**
 * Copyright 2026 Jeanmarcos Juarez
 * SPDX-License-Identifier: OSL-3.0 OR AFL-3.0
 */
declare(strict_types=1);

namespace Magento\InventoryCatalogAdminUi\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class CronExpression extends Value
{
    private const FIELD_BOUNDS = [
        [0, 59],
        [0, 23],
        [1, 31],
        [1, 12],
        [0, 7],
    ];

    private const MONTH_NAMES = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4,
        'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8,
        'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    private const DAY_NAMES = [
        'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3,
        'thu' => 4, 'fri' => 5, 'sat' => 6,
    ];

    /**
     * Validate cron expression before persisting configuration value.
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $expr = trim((string)$this->getValue());
        if (!$this->isValid($expr)) {
            throw new LocalizedException(__('Invalid cron expression: "%1".', $expr));
        }

        $this->setValue($expr);

        return parent::beforeSave();
    }

    /**
     * Validate a five-field cron expression.
     *
     * @param string $expr
     * @return bool
     */
    private function isValid(string $expr): bool
    {
        if ($expr === '') {
            return false;
        }

        $parts = preg_split('/\s+/', $expr, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts) || count($parts) !== 5) {
            return false;
        }

        foreach ($parts as $index => $part) {
            if (!$this->isValidField($part, $index)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate a single cron field against its allowed range.
     *
     * @param string $field
     * @param int $index
     * @return bool
     */
    private function isValidField(string $field, int $index): bool
    {
        [$min, $max] = self::FIELD_BOUNDS[$index];
        foreach (explode(',', $field) as $segment) {
            if (!$this->isValidSegment($segment, $index, $min, $max)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate one comma-separated cron segment with optional step.
     *
     * @param string $segment
     * @param int $index
     * @param int $min
     * @param int $max
     * @return bool
     */
    private function isValidSegment(string $segment, int $index, int $min, int $max): bool
    {
        if ($segment === '') {
            return false;
        }

        $base = $this->stripStep($segment);
        if ($base === null) {
            return false;
        }
        if ($base === '*') {
            return true;
        }

        return $this->isValidRange($base, $index, $min, $max);
    }

    /**
     * Validate and remove an optional "/step" suffix from a cron segment, or return null if invalid.
     *
     * @param string $segment
     * @return string|null
     */
    private function stripStep(string $segment): ?string
    {
        $stepParts = explode('/', $segment);
        if (count($stepParts) === 1) {
            return $stepParts[0];
        }
        if (count($stepParts) > 2 || !ctype_digit($stepParts[1]) || (int)$stepParts[1] < 1) {
            return null;
        }

        return $stepParts[0];
    }

    /**
     * Validate a single cron value or "start-end" range against allowed bounds.
     *
     * @param string $base
     * @param int $index
     * @param int $min
     * @param int $max
     * @return bool
     */
    private function isValidRange(string $base, int $index, int $min, int $max): bool
    {
        $rangeParts = explode('-', $base);
        if (count($rangeParts) > 2) {
            return false;
        }

        $start = $this->parseValue($rangeParts[0], $index);
        if ($start === null || $start < $min || $start > $max) {
            return false;
        }

        if (count($rangeParts) === 1) {
            return true;
        }

        $end = $this->parseValue($rangeParts[1], $index);

        return $end !== null && $end >= $start && $end <= $max;
    }

    /**
     * Parse a numeric or named cron field token.
     *
     * @param string $token
     * @param int $index
     * @return int|null
     */
    private function parseValue(string $token, int $index): ?int
    {
        if (ctype_digit($token)) {
            return (int)$token;
        }

        $lower = strtolower($token);
        if ($index === 3 && isset(self::MONTH_NAMES[$lower])) {
            return self::MONTH_NAMES[$lower];
        }
        if ($index === 4 && isset(self::DAY_NAMES[$lower])) {
            return self::DAY_NAMES[$lower];
        }

        return null;
    }
}
