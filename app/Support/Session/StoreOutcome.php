<?php

namespace App\Support\Session;

/**
 * What a refused request means for the user (E01-REQ-40). Each case has the
 * one message the ticket fixes. UNKNOWN never claims that nothing was saved.
 */
enum StoreOutcome: string
{
    /** Request attribute set once the account and its workspace are written (Register), so the outcome is CREATED. */
    public const ACCOUNT_CREATED = 'samian.account_created';

    /** Request attribute set when the request was refused with a 503. Its session changes are not saved. */
    public const REFUSED = 'samian.store_refused';

    /** Request attribute set once the stored session is removed at logout, so nothing may say "still signed in". */
    public const SIGNED_OUT = 'samian.signed_out';

    case NotDone = 'not_done';
    case LoginNotSaved = 'login_not_saved';
    case SwitchFailed = 'switch_failed';
    case Unknown = 'unknown';
    case StillSignedIn = 'still_signed_in';
    case Created = 'created';
    case Incomplete = 'incomplete';

    public function message(): string
    {
        return match ($this) {
            self::NotDone => 'ระบบไม่ว่างชั่วคราว ยังไม่ได้ทำรายการ ลองใหม่อีกครั้ง',
            self::LoginNotSaved => 'ยังไม่ได้เข้าสู่ระบบ โหลดหน้าใหม่แล้วลองอีกครั้ง',
            self::SwitchFailed => 'ยังไม่ได้สลับบัญชี คุณยังอยู่บัญชีเดิม',
            self::Unknown => 'ยังยืนยันผลไม่ได้ เปิดหน้าใหม่แล้วตรวจก่อนทำซ้ำ',
            self::StillSignedIn => 'ยังไม่ได้ออกจากระบบ คุณยังเข้าสู่ระบบอยู่ ลองออกจากระบบอีกครั้ง',
            self::Created => 'สร้างบัญชีแล้ว แต่ยังไม่ได้เข้าสู่ระบบ เข้าสู่ระบบด้วยอีเมลและรหัสผ่านที่เพิ่งตั้ง',
            self::Incomplete => 'สร้างบัญชียังไม่ครบ กดสมัครอีกครั้งด้วยอีเมลและรหัสผ่านเดิม',
        };
    }
}
