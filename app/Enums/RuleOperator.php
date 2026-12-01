<?php

namespace App\Enums;

enum RuleOperator: string
{
    case GreaterThan = '>';
    case LessThan = '<';

    public function isBrokenBy(float $value, float $threshold): bool
    {
        return match ($this) {
            self::GreaterThan => $value > $threshold,
            self::LessThan => $value < $threshold,
        };
    }

    /**
     * The SQL comparison matching readings that do not break the rule.
     */
    public function inverse(): string
    {
        return match ($this) {
            self::GreaterThan => '<=',
            self::LessThan => '>=',
        };
    }
}
