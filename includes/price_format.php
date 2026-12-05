<?php
/** Shared display formatting for purchase and public prices. */
declare(strict_types=1);

/**
 * Format a stored price for display without changing its stored precision.
 * EUR amounts use two decimals, a dot separator, and a trailing euro sign.
 */
function grompil_format_price(mixed $amount, string $currencyCode = 'EUR'): string
{
    if (!is_scalar($amount)) {
        return '';
    }
    $value = trim((string) $amount);
    if ($value === '' || !is_numeric($value)) {
        return '';
    }

    $formatted = number_format((float) $value, 2, '.', '');
    $currencyCode = strtoupper(trim($currencyCode));
    return $currencyCode === 'EUR' || $currencyCode === ''
        ? $formatted . '€'
        : $formatted . ' ' . $currencyCode;
}
