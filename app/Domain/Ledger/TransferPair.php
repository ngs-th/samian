<?php

namespace App\Domain\Ledger;

use Illuminate\Database\Connection;

/**
 * Finds the other leg of one transfer (E01-REQ-62), for the writer and the
 * reader alike.
 */
final class TransferPair
{
    /**
     * LedgerWriter inserts the outgoing leg and then the incoming leg in one
     * IMMEDIATE transaction, so their ids are neighbours: that is the identity
     * of a transfer. Accounts and amount match every similar transfer, so they
     * only confirm the neighbour. Null when the row is not a transfer leg or
     * its neighbour is not its other leg.
     */
    public static function otherLeg(Connection $connection, string $tenantId, int $legId): ?object
    {
        $find = static fn (int $id): ?object => $connection->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->where('kind', LedgerTransaction::KIND_TRANSFER)
            ->first();

        $leg = $find($legId);
        if ($leg === null) {
            return null;
        }

        $outgoing = (int) $leg->signed_satang < 0;
        $other = $find($outgoing ? $legId + 1 : $legId - 1);
        if ($other === null) {
            return null;
        }

        [$out, $in] = $outgoing ? [$leg, $other] : [$other, $leg];

        $sameTransfer = (int) $out->signed_satang < 0
            && (int) $in->signed_satang === -(int) $out->signed_satang
            && $out->idempotency_key !== null
            && $in->idempotency_key === null
            && $out->payload_hash === $in->payload_hash
            && $out->confirmed_at === $in->confirmed_at
            && (int) $out->account_id === (int) $in->counterpart_account_id
            && (int) $out->counterpart_account_id === (int) $in->account_id;

        return $sameTransfer ? $other : null;
    }
}
