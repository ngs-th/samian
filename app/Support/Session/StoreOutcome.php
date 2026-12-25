<?php

namespace App\Support\Session;

/**
 * What a refused request means for the user (E01-REQ-40). Each case has the
 * one message the ticket fixes. UNKNOWN never claims that nothing was saved.
 */
enum StoreOutcome: string
{
    /** Request attribute set once a new account row is written (Register), so the outcome stays UNKNOWN. */
    public const ACCOUNT_CREATED = 'samian.account_created';

    /** Request attribute set when the request was refused with a 503. Its session changes are not saved. */
    public const REFUSED = 'samian.store_refused';

    case NotDone = 'not_done';
    case LoginNotSaved = 'login_not_saved';
    case SwitchFailed = 'switch_failed';
    case Unknown = 'unknown';

    public function message(): string
    {
        return match ($this) {
            self::NotDone => 'ระบบไม่ว่างชั่วคราว ยังไม่ได้ทำรายการ ลองใหม่อีกครั้ง',
            self::LoginNotSaved => 'ยังไม่ได้เข้าสู่ระบบ โหลดหน้าใหม่แล้วลองอีกครั้ง',
            self::SwitchFailed => 'ยังไม่ได้สลับบัญชี คุณยังอยู่บัญชีเดิม',
            self::Unknown => 'ยังยืนยันผลไม่ได้ เปิดหน้าใหม่แล้วตรวจก่อนทำซ้ำ',
        };
    }
}
