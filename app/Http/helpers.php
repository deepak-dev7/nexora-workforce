<?php
declare(strict_types=1);

function env(string $key, string $default = ''): string
{
    $local = getenv($key, true);
    return $local === false ? (string) ($_ENV[$key] ?? $_SERVER[$key] ?? $default) : $local;
}
function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function route(string $path, array $params = []): string { return $path . ($params ? '?' . http_build_query($params) : ''); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf()) . '">'; }
function flash(string $message, string $type = 'success'): void { $_SESSION['flash'] = [$type, $message]; }
function redirect(string $path): never { header('Location: ' . $path, true, 303); exit; }
function view_file(string $view, array $vars = []): void
{
    extract($vars, EXTR_SKIP);
    require BASE_PATH . '/resources/views/' . $view . '.php';
}
function status_label(string $status): string
{
    return match ($status) {
        'weekly_off' => 'Weekly off', 'half_day' => 'Half day', 'paid_leave' => 'Paid leave',
        'unpaid_leave' => 'Unpaid leave', 'missing' => 'Not recorded', 'payroll_hold' => 'Pending approval',
        'cancel_requested' => 'Cancellation requested', default => ucfirst(str_replace('_', ' ', $status))
    };
}
function icon(string $name, string $size = ''): string
{
    return '<svg class="icon ' . e($size) . '" aria-hidden="true"><use href="/assets/icons.svg#' . e($name) . '"></use></svg>';
}
function currency(string $code, int|string $minor): string
{
    $digits = ['INR' => 2, 'USD' => 2, 'EUR' => 2, 'GBP' => 2, 'JPY' => 0];
    $symbols = ['INR' => '₹', 'USD' => '$', 'EUR' => '€', 'GBP' => '£', 'JPY' => '¥'];
    $number = Nexora\Domain\Money::decimal((int) $minor, $digits[$code] ?? 2);
    $negative = str_starts_with($number, '-');
    $number = ltrim($number, '-');
    [$whole, $fraction] = array_pad(explode('.', $number), 2, null);
    if ($code === 'INR' && strlen($whole) > 3) {
        $whole = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', substr($whole,0,-3)) . ',' . substr($whole,-3);
    } else {
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
    }
    return ($negative ? '−' : '') . ($symbols[$code] ?? $code . ' ') . $whole . ($fraction === null ? '' : '.' . $fraction);
}
function date_label(?string $value, string $format = 'd M Y'): string
{
    return $value ? (new DateTimeImmutable($value))->format($format) : '—';
}
