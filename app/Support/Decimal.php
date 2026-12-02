<?php

namespace App\Support;

use InvalidArgumentException;

class Decimal
{
    /**
     * Normalize a numeric value into a canonical decimal string without float conversion.
     */
    public static function normalize(int|float|string|null $value, int $scale = 2): string
    {
        if ($value === null || $value === '') {
            return self::zero($scale);
        }

        if (is_int($value)) {
            return bcadd((string) $value, '0', $scale);
        }

        $str = trim((string) $value);
        if (!preg_match('/^[+-]?(\d+\.?\d*|\.\d+)$/', $str)) {
            throw new InvalidArgumentException("Invalid decimal value: {$str}");
        }

        return self::round($str, $scale);
    }

    public static function zero(int $scale = 2): string
    {
        return $scale > 0 ? '0.' . str_repeat('0', $scale) : '0';
    }

    public static function money(int|float|string|null $value): string
    {
        return self::normalize($value, 2);
    }

    public static function qty(int|float|string|null $value): string
    {
        return self::normalize($value, 3);
    }

    /**
     * Round a decimal string using half-up rounding via bcmath.
     */
    public static function round(int|float|string $value, int $scale = 2): string
    {
        $str = trim((string) $value);
        if (!preg_match('/^[+-]?(\d+\.?\d*|\.\d+)$/', $str)) {
            throw new InvalidArgumentException("Invalid decimal value: {$str}");
        }

        $negative = str_starts_with($str, '-');
        $abs = ltrim($str, '+-');
        if (str_starts_with($abs, '.')) {
            $abs = '0' . $abs;
        }

        $parts = explode('.', $abs, 2);
        $intPart = ltrim($parts[0], '0') ?: '0';
        $fracPart = $parts[1] ?? '';

        if (strlen($fracPart) <= $scale) {
            $padded = str_pad($fracPart, $scale, '0');
            $res = $scale > 0 ? "{$intPart}.{$padded}" : $intPart;
            return ($negative && bccomp($res, '0', $scale) !== 0) ? "-{$res}" : $res;
        }

        $truncated = $scale > 0 ? "{$intPart}." . substr($fracPart, 0, $scale) : $intPart;
        $nextDigit = (int) $fracPart[$scale];

        if ($nextDigit >= 5) {
            $increment = $scale > 0 ? '0.' . str_repeat('0', $scale - 1) . '1' : '1';
            $truncated = bcadd($truncated, $increment, $scale);
        }

        if ($negative && bccomp($truncated, '0', $scale) !== 0) {
            return '-' . $truncated;
        }

        return $truncated;
    }

    public static function add(int|float|string|null $a, int|float|string|null $b, int $scale = 2): string
    {
        $sum = bcadd(self::normalize($a, $scale + 2), self::normalize($b, $scale + 2), $scale + 2);
        return self::round($sum, $scale);
    }

    public static function sub(int|float|string|null $a, int|float|string|null $b, int $scale = 2): string
    {
        $diff = bcsub(self::normalize($a, $scale + 2), self::normalize($b, $scale + 2), $scale + 2);
        return self::round($diff, $scale);
    }

    public static function mul(int|float|string|null $a, int|float|string|null $b, int $scale = 2): string
    {
        $prod = bcmul(self::normalize($a, $scale + 4), self::normalize($b, $scale + 4), $scale + 6);
        return self::round($prod, $scale);
    }

    public static function div(int|float|string|null $a, int|float|string|null $b, int $scale = 2): string
    {
        $divisor = self::normalize($b, $scale + 4);
        if (bccomp($divisor, '0', $scale + 4) === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }
        $quot = bcdiv(self::normalize($a, $scale + 4), $divisor, $scale + 4);
        return self::round($quot, $scale);
    }

    public static function comp(int|float|string|null $a, int|float|string|null $b, int $scale = 2): int
    {
        return bccomp(self::normalize($a, $scale), self::normalize($b, $scale), $scale);
    }

    public static function gt(int|float|string|null $a, int|float|string|null $b, int $scale = 2): bool
    {
        return self::comp($a, $b, $scale) > 0;
    }

    public static function gte(int|float|string|null $a, int|float|string|null $b, int $scale = 2): bool
    {
        return self::comp($a, $b, $scale) >= 0;
    }

    public static function lt(int|float|string|null $a, int|float|string|null $b, int $scale = 2): bool
    {
        return self::comp($a, $b, $scale) < 0;
    }

    public static function lte(int|float|string|null $a, int|float|string|null $b, int $scale = 2): bool
    {
        return self::comp($a, $b, $scale) <= 0;
    }

    public static function eq(int|float|string|null $a, int|float|string|null $b, int $scale = 2): bool
    {
        return self::comp($a, $b, $scale) === 0;
    }

    public static function max(int|float|string|null $a, int|float|string|null $b, int $scale = 2): string
    {
        $na = self::normalize($a, $scale);
        $nb = self::normalize($b, $scale);
        return bccomp($na, $nb, $scale) >= 0 ? $na : $nb;
    }

    public static function min(int|float|string|null $a, int|float|string|null $b, int $scale = 2): string
    {
        $na = self::normalize($a, $scale);
        $nb = self::normalize($b, $scale);
        return bccomp($na, $nb, $scale) <= 0 ? $na : $nb;
    }

    public static function sum(iterable $values, int $scale = 2): string
    {
        $total = self::zero($scale + 2);
        foreach ($values as $value) {
            $total = bcadd($total, self::normalize($value, $scale + 2), $scale + 2);
        }
        return self::round($total, $scale);
    }

    /**
     * Format a decimal string with thousands separators without float conversion.
     */
    public static function format(int|float|string|null $value, int $scale = 2): string
    {
        $normalized = self::normalize($value, $scale);
        $negative = str_starts_with($normalized, '-');
        $abs = ltrim($normalized, '-');
        $parts = explode('.', $abs, 2);
        $intPart = $parts[0];
        $fracPart = $parts[1] ?? '';

        $rev = strrev($intPart);
        $chunks = str_split($rev, 3);
        $formattedInt = strrev(implode(',', $chunks));

        $result = $scale > 0 ? "{$formattedInt}.{$fracPart}" : $formattedInt;
        return $negative ? "-{$result}" : $result;
    }
}
