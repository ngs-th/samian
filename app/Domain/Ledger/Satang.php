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
     * Largest amount or balance a ledger may store, 2^53 - 1 satang either
     * side of zero: past it JavaScript-based export tools round (E01-REQ-58).
     */
    public const MAX_STORED = 9_007_199_254_740_991;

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

    /**
     * Signed ledger amount: "+ ฿ 10,400.00" for inflows, "− ฿ 590.00" for
     * outflows, "฿ 0.00" for zero. Sign is always explicit (DESIGN §2).
     */
    public static function signed(int $satang): string
    {
        if ($satang < 0) {
            return '− ฿ '.self::toDisplay(-$satang);
        }

        if ($satang === 0) {
            return '฿ 0.00';
        }

        return '+ ฿ '.self::toDisplay($satang);
    }

    /**
     * Thai spoken amount for aria-label, e.g. "จ่ายออก หนึ่งร้อยยี่สิบบาท".
     */
    public static function aria(int $satang): string
    {
        $words = $satang < 0 ? 'จ่ายออก' : ($satang === 0 ? 'ยอดศูนย์' : 'รับเข้า');

        return $words.' '.self::words($satang);
    }

    public static function words(int $satang): string
    {
        $baht = intdiv(abs($satang), 100);
        $st = abs($satang) % 100;
        $bahtText = self::thaiNumber($baht).'บาท';
        $stText = $st === 0 ? 'ถ้วน' : self::thaiNumber($st).'สตางค์';

        return $bahtText.$stText;
    }

    /**
     * Thai Buddhist-era short date, e.g. "20 ธ.ค. 2569".
     */
    public static function thaiDate(string $isoDate): string
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate);
        if (! $parsed) {
            return $isoDate;
        }

        $months = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

        return $parsed->format('j').' '.$months[(int) $parsed->format('n')].' '.((int) $parsed->format('Y') + 543);
    }

    private static function thaiNumber(int $number): string
    {
        if ($number === 0) {
            return 'ศูนย์';
        }

        $digits = ['', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
        $positions = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน'];
        $text = '';
        $million = intdiv($number, 1_000_000);
        $rest = $number % 1_000_000;

        if ($million > 0) {
            $text .= self::thaiNumber($million).'ล้าน';
        }

        $s = (string) $rest;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $d = (int) $s[$i];
            $pos = $len - $i - 1;
            if ($d === 0) {
                continue;
            }
            if ($pos === 1 && $d === 1) {
                $text .= 'สิบ';
            } elseif ($pos === 1 && $d === 2) {
                $text .= 'ยี่สิบ';
            } elseif ($pos === 0 && $d === 1 && $len > 1) {
                $text .= 'เอ็ด';
            } else {
                $text .= $digits[$d].($positions[$pos] ?? '');
            }
        }

        return $text;
    }
}
