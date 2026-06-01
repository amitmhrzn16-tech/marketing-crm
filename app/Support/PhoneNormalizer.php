<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Canonicalizes Nepali mobile numbers to a single comparable form so the
 * marketing and accounting systems dedupe the same person regardless of how
 * the number was typed: "+977 980-1234567", "9801234567", "0980-1234567" all
 * collapse to "9801234567".
 *
 * Must stay byte-for-byte equivalent to the accounting system's
 * App\Support\PhoneNormalizer — the two share this as their match key.
 * Returns null when the input can't be a real mobile (caller skips it).
 */
class PhoneNormalizer
{
    public static function canonical(?string $raw): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw);

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) > 10 && str_starts_with($digits, '977')) {
            $digits = substr($digits, 3);
        }

        $digits = ltrim($digits, '0');

        if (strlen($digits) >= 10) {
            $digits = substr($digits, -10);
        }

        return (strlen($digits) === 10 && $digits[0] === '9') ? $digits : null;
    }
}
