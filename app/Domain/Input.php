<?php
declare(strict_types=1);
namespace Nexora\Domain;

use DateTimeImmutable;
use Nexora\Http\Problem;

final class Input
{
    public static function text(array $data, string $key, int $max, bool $required = true, ?string $label = null): ?string
    {
        $value = isset($data[$key]) && is_scalar($data[$key]) ? trim((string) $data[$key]) : '';
        $label ??= ucfirst(str_replace('_', ' ', $key));
        if (($required && $value === '') || mb_strlen($value) > $max || str_contains($value, "\0")) {
            throw new Problem("$label " . ($required ? 'is required and ' : '') . "must be at most $max characters.");
        }
        return $value === '' ? null : $value;
    }

    public static function integer(mixed $value, int $min, int $max, string $label): int
    {
        $result = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($result === false) {
            throw new Problem("$label must be a whole number between $min and $max.");
        }
        return $result;
    }

    public static function id(mixed $value): int { return self::integer($value, 1, PHP_INT_MAX, 'Record'); }

    public static function date(mixed $value, string $label = 'Date'): string
    {
        $text = is_scalar($value) ? (string) $value : '';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);
        if (!$date || $date->format('Y-m-d') !== $text || $text < '1900-01-01' || $text > '2199-12-31') {
            throw new Problem("$label must be a valid date.");
        }
        return $text;
    }

    public static function month(mixed $value): string { return self::date(is_string($value) ? $value . '-01' : '', 'Period'); }

    public static function time(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
            throw new Problem('Enter a valid time.');
        }
        return $value;
    }

    public static function choice(mixed $value, array $options, string $label): string
    {
        if (!is_string($value) || !in_array($value, $options, true)) {
            throw new Problem("Select a valid $label.");
        }
        return $value;
    }

    public static function email(array $data, string $key = 'email', bool $required = true): ?string
    {
        $email = self::text($data, $key, 200, $required);
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Problem('Enter a valid email address.');
        }
        return $email === null ? null : strtolower($email);
    }

    public static function password(array $data, string $key = 'password'): string
    {
        $password = $data[$key] ?? '';
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new Problem('Use a password between 12 and 72 bytes.');
        }
        return $password;
    }

    public static function workdays(mixed $items): string
    {
        if (!is_array($items) || !$items || count($items) > 7) {
            throw new Problem('Select one or more working days.');
        }
        $days = array_unique(array_map(static fn ($item) => self::integer($item, 1, 7, 'Weekday'), $items));
        sort($days);
        return implode(',', $days);
    }
}
