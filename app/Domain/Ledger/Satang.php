<?php

namespace App\Domain\Ledger;

use InvalidArgumentException;

/**
 * Integer satang money math (INV-2). Money is always an integer number of
 * satang; parsing and formatting use decimal strings only, never floats.
 */
final class Satang
{
    /** Maximum 13 integer digits, e.g. 9999999999999.99 THB. */
    public const MAX_DIGITS = 13;

    /** Largest representable amount: 13 digits in satang units (10^15 - 1). */
    public const MAX = 999_999_999_999_999;

    /**
     * Parse an exact decimal string with at most 2 decimal places into satang.
     * Empty, malformed, 3+ decimals, or overflow input is rejected with a
     * distinct reason code.
     */
    public static function fromDecimalString(string $amount): int
    {
        $trimmed = trim($amount);

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $trimmed, $shape) !== 1) {
            throw new InvalidArgumentException('AMOUNT_INVALID');
        }

        $fraction = $shape[3] ?? '';

        if (strlen($fraction) > 2) {
            throw new InvalidArgumentException('AMOUNT_TOO_MANY_DECIMALS');
        }

        $whole = ltrim($shape[2], '0');
        $whole = $whole === '' ? '0' : $whole;

        if (strlen($whole) > self::MAX_DIGITS) {
            throw new InvalidArgumentException('AMOUNT_OVERFLOW');
        }

        $satang = ((int) $whole) * 100 + (int) str_pad($fraction, 2, '0');

        if ($satang > self::MAX) {
            throw new InvalidArgumentException('AMOUNT_OVERFLOW');
        }

        return $shape[1] === '-' ? -$satang : $satang;
    }

    /**
     * Format satang as a plain decimal string, e.g. "10400.00" or "-12000.00".
     */
    public static function toDecimalString(int $satang): string
    {
        $sign = $satang < 0 ? '-' : '';
        $abs = $satang < 0 ? -$satang : $satang;

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * Format satang as a Thai baht display string with comma groups and 2 decimals,
     * e.g. "152,340.00" (the caller prefixes ฿ or − ฿).
     */
    public static function toDisplay(int $satang): string
    {
        $sign = $satang < 0 ? '-' : '';
        $abs = $satang < 0 ? -$satang : $satang;

        return $sign.number_format(intdiv($abs, 100)).'.'.sprintf('%02d', $abs % 100);
    }

    /**
     * Format satang as a signed hero value: "฿ 152,340.00" for positive,
     * "− ฿ 12,000.00" for negative, "฿ 0.00" for zero.
     */
    public static function hero(int $satang): string
    {
        if ($satang < 0) {
            return '− ฿ '.self::toDisplay(-$satang);
        }

        return '฿ '.self::toDisplay($satang);
    }
}
