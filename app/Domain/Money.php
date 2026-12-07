<?php
declare(strict_types=1);
namespace Nexora\Domain;

use Nexora\Http\Problem;

final class Money
{
    public static function parse(mixed $value, int $scale = 2, string $label = 'Amount', int $max = 99999999999): int
    {
        $text = is_scalar($value) ? trim((string) $value) : '';
        $pattern = $scale === 0 ? '/^\d{1,11}$/' : '/^\d{1,11}(?:\.\d{1,' . $scale . '})?$/';
        if (!preg_match($pattern, $text)) {
            throw new Problem("$label must be a non-negative number with at most $scale decimal places.");
        }
        [$whole, $decimal] = array_pad(explode('.', $text), 2, '');
        $result = (int) ($whole . str_pad($decimal, $scale, '0'));
        if ($result > $max) {
            throw new Problem("$label exceeds the allowed limit.");
        }
        return $result;
    }

    public static function decimal(int $value, int $scale = 2): string
    {
        if ($scale === 0) {
            return (string) $value;
        }
        $digits = str_pad(ltrim((string) $value, '-'), $scale + 1, '0', STR_PAD_LEFT);
        return ($value < 0 ? '-' : '') . substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
    }

    // All factors are non-negative. Round the rational result half up to a minor unit.
    public static function ratio(int|array $factors, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new \InvalidArgumentException('A positive denominator is required.');
        }
        $numerator = '1';
        foreach ((array) $factors as $value) {
            $numerator = bcmul($numerator, (string) $value, 0);
        }
        $rounded = bcdiv(bcadd(bcmul($numerator, '2', 0), (string) $denominator, 0), (string) ($denominator * 2), 0);
        if (bccomp($rounded, (string) PHP_INT_MAX, 0) > 0) {
            throw new Problem('The calculated amount exceeds the allowed limit.');
        }
        return (int) $rounded;
    }
}
