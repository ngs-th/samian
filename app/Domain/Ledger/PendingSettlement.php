<?php

namespace App\Domain\Ledger;

final class PendingSettlement
{
    public function __construct(
        public readonly int $id,
        public readonly string $tenantId,
        public readonly int $pendingItemId,
        public readonly int $transactionId,
        public readonly int $cashSatang,
        public readonly int $whtSatang,
        public readonly ?int $vatSatang,
        public readonly string $effectiveDate,
        public readonly string $status,
        public readonly string $accountName,
        public readonly ?string $createdAt = null,
    ) {}

    public function countedSatang(): int
    {
        return $this->cashSatang + $this->whtSatang;
    }

    public function isReversed(): bool
    {
        return $this->status === 'reversed';
    }

    public function statusLabel(): string
    {
        return $this->isReversed() ? 'กลับรายการแล้ว' : 'ชำระแล้ว';
    }
}
