<?php

namespace App\Domain\Ledger;

use App\Domain\Ledger\Exceptions\LedgerRejectedException;
use App\Domain\Tenant\Support\WorkspaceSession;

/**
 * Live workspace epoch source for the write gate, overridable in CLI/queue
 * contexts where no HTTP session exists.
 */
final class LedgerContext
{
    private static ?\Closure $epochResolver = null;

    public static function setEpochResolver(?\Closure $resolver): void
    {
        self::$epochResolver = $resolver;
    }

    public static function epoch(): int
    {
        if (self::$epochResolver !== null) {
            return (int) (self::$epochResolver)();
        }

        return WorkspaceSession::epoch();
    }

    public static function assertCurrent(int $boundEpoch): void
    {
        // A negative epoch means no valid workspace epoch, so it never passes.
        if ($boundEpoch < 0 || $boundEpoch !== self::epoch()) {
            throw new LedgerRejectedException('WORKSPACE_STALE_EPOCH', 'แท็บนี้ใช้บันทึกต่อไม่ได้');
        }
    }
}
