<?php

namespace App\Domain\Ledger;

/**
 * An allocation bucket: a plan for spending real cash, never a real account
 * balance (AD-11). Stored per tenant in allocation_buckets, separate from
 * financial_accounts.
 */
final readonly class AllocationBucket
{
    public function __construct(
        public int $id,
        public string $tenantId,
        public string $name,
        public int $balanceSatang,
        public string $status,
    ) {}

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }
}
