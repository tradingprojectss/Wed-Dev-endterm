<?php
declare(strict_types=1);

/**
 * validation.php — server-side validation and sanitizing helpers.
 * Client-side checks in the browser are only a convenience; these are the real checks.
 */

/** Single-line text: trims and collapses whitespace, strips control characters. */
function clean_line(mixed $v): string
{
    if (!is_string($v)) {
        return '';
    }
    $v = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $v) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $v) ?? '');
}

/** Multi-line text: trims, normalizes line breaks, strips other control characters. */
function clean_text(mixed $v): string
{
    if (!is_string($v)) {
        return '';
    }
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return trim($v);
}

function len(string $v): int
{
    return mb_strlen($v, 'UTF-8');
}

function is_valid_name(string $v): bool
{
    return (bool) preg_match('/^[\p{L}][\p{L}\s\'-]{1,59}$/u', $v);
}

function is_valid_email(string $v): bool
{
    return len($v) <= 190 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
}

function is_valid_phone(string $v): bool
{
    if (!preg_match('/^\+?[0-9\s()\-]+$/', $v)) {
        return false;
    }
    $digits = strlen(preg_replace('/\D/', '', $v) ?? '');
    return $digits >= 10 && $digits <= 15;
}

/** Returns an error message or '' when the password is acceptable. */
function password_problem(string $pw): string
{
    if (strlen($pw) < 8) {
        return 'Password must be at least 8 characters long';
    }
    if (strlen($pw) > 72) {                         // bcrypt limit
        return 'Password is too long (max 72 characters)';
    }
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
        return 'Password must contain letters and digits';
    }
    return '';
}

/** Returns an error message or '' for an empty or valid YYYY-MM-DD date of birth. */
function dob_problem(string $v, int $minAge = 15): string
{
    if ($v === '') {
        return '';
    }
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v) {
        return 'Please enter a valid date';
    }
    $now = new DateTime('today');
    if ($d > $now) {
        return 'Date cannot be in the future';
    }
    if ((int) $d->format('Y') < 1920) {
        return 'Please enter a realistic date';
    }
    if ($d > (clone $now)->modify("-{$minAge} years")) {
        return "You must be at least {$minAge} years old";
    }
    return '';
}

function valid_time(string $v): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:00)?$/', $v);
}

/** Integer in range from user input (accepts int or numeric string); returns null if invalid. */
function int_in(mixed $v, int $min, int $max): ?int
{
    if (is_int($v)) {
        $n = $v;
    } elseif (is_string($v) && preg_match('/^-?\d+$/', trim($v))) {
        $n = (int) $v;
    } else {
        return null;
    }
    return ($n >= $min && $n <= $max) ? $n : null;
}

/** Page number / page size from the query string, clamped to safe values. */
function paging(int $defaultSize = 6, int $maxSize = 50): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $size = (int) ($_GET['per_page'] ?? $defaultSize);
    $size = min($maxSize, max(1, $size));
    return [$page, $size, ($page - 1) * $size];
}

function pagination_meta(int $total, int $page, int $size): array
{
    return ['total' => $total, 'page' => $page, 'per_page' => $size, 'pages' => max(1, (int) ceil($total / $size))];
}

/** Escapes LIKE wildcards in a search term. */
function like_escape(string $v): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $v);
}
