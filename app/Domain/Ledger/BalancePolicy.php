<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;

/**
 * Balance rules per real-account type (E01-REQ-08, AD-11):
 * - cash and bank are assets and can never go negative in S2 (no overdraft flag yet)
 * - credit_card is a liability: balance stays at or below zero and within its limit
 */
final class BalancePolicy
{
    public const TYPES = ['cash', 'bank', 'credit_card'];

    public static function assert(string $type, int $newBalanceSatang, ?int $creditLimitSatang = null): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new LedgerRejectedException('ACCOUNT_TYPE_INVALID', 'ชนิดบัญชีไม่ถูกต้อง');
        }

        self::assertStorable($newBalanceSatang);

        if ($type === 'credit_card') {
            if ($newBalanceSatang > 0) {
                throw new LedgerRejectedException('CARD_OVERPAYMENT', 'ยอดบัตรเครดิตต้องเป็นศูนย์หรือติดลบ (ยอดหนี้)');
            }

            if ($creditLimitSatang !== null && $newBalanceSatang < 0 && -$newBalanceSatang > $creditLimitSatang) {
                throw new LedgerRejectedException('CARD_LIMIT_EXCEEDED', 'ยอดหนี้บัตรเครดิตเกินวงเงินที่กำหนด');
            }

            return;
        }

        if ($newBalanceSatang < 0) {
            throw new LedgerRejectedException('NEGATIVE_NOT_ALLOWED', 'บัญชีเงินสดและธนาคารมียอดติดลบไม่ได้');
        }
    }

    /** Refuses a balance past the stored limit before anything is written (E01-REQ-58). */
    public static function assertStorable(int $balanceSatang): void
    {
        if ($balanceSatang > Satang::MAX_STORED || $balanceSatang < -Satang::MAX_STORED) {
            throw new LedgerRejectedException('AMOUNT_OVERFLOW', 'บันทึกไม่ได้ เพราะยอดคงเหลือจะเกิน 90,071,992,547,409.91 บาท');
        }
    }
}
