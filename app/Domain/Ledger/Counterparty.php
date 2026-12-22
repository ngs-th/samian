<?php

namespace App\Domain\Ledger;

/**
 * A per-tenant counterparty (creditor / debtor / customer / vendor).
 * Archived counterparties stay visible on historical ledger rows but can no
 * longer be chosen for new entries (E02-REQ-02/03). Monetary balances arrive
 * with pending items in E02-S2.
 */
final readonly class Counterparty
{
    public const ROLES = ['general', 'customer', 'vendor', 'both'];

    public const ROLE_LABELS = [
        'general' => 'ทั่วไป',
        'customer' => 'ลูกค้า / ลูกหนี้',
        'vendor' => 'ผู้ขาย / เจ้าหนี้',
        'both' => 'ทั้งสองฝ่าย',
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    public function __construct(
        public int $id,
        public string $tenantId,
        public string $name,
        public string $roleHint,
        public ?string $taxId,
        public ?string $email,
        public ?string $phone,
        public ?string $address,
        public ?string $notes,
        public string $status,
        public ?string $archivedAt,
    ) {}

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->roleHint] ?? $this->roleHint;
    }
}
