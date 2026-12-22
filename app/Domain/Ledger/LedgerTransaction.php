<?php

namespace App\Domain\Ledger;

/**
 * A confirmed ledger entry. Confirmed entries are immutable: they are never
 * edited or deleted in place; a reversal is a separate linked entry
 * (AD-11, E01-REQ-18). Amounts are integer satang (INV-2). WHT/VAT are kept
 * separate from the real cash amount: null means "not specified", 0 means
 * "explicitly zero" (E01-REQ-17).
 */
final readonly class LedgerTransaction
{
    public const KIND_INCOME = 'income';

    public const KIND_EXPENSE = 'expense';

    public const KIND_TRANSFER = 'transfer';

    public const KIND_REVERSAL = 'reversal';

    public const KIND_LABELS = [
        'income' => 'รับ',
        'expense' => 'จ่าย',
        'transfer' => 'โอน',
        'reversal' => 'กลับรายการ',
    ];

    public const KIND_ICONS = [
        'income' => 'arrow-down-tray',
        'expense' => 'arrow-up-tray',
        'transfer' => 'arrows-right-left',
        'reversal' => 'arrow-uturn-left',
    ];

    public function __construct(
        public int $id,
        public string $tenantId,
        public string $kind,
        public string $status,
        public string $effectiveDate,
        public string $description,
        public int $accountId,
        public string $accountName,
        public ?int $counterpartAccountId,
        public ?string $counterpartAccountName,
        public int $amountSatang,
        public int $signedSatang,
        public ?int $bucketId,
        public ?string $bucketName,
        public ?int $vatSatang,
        public ?int $whtSatang,
        public ?string $taxEffectiveDate,
        public ?string $taxType,
        public ?string $taxDirection,
        public ?string $taxEventId,
        public ?int $reversesId,
        public string $source,
        public string $actorScope,
        public string $confirmedAt,
        public ?int $counterpartyId = null,
        public ?string $counterpartyName = null,
    ) {}

    public function isReversed(): bool
    {
        return $this->status === 'voided';
    }

    public function isReversal(): bool
    {
        return $this->kind === self::KIND_REVERSAL;
    }

    public function kindLabel(): string
    {
        return self::KIND_LABELS[$this->kind] ?? $this->kind;
    }

    public function kindIcon(): string
    {
        return self::KIND_ICONS[$this->kind] ?? 'list-bullet';
    }

    /**
     * Reversal rows flow opposite to the original leg they undo.
     */
    public function isTransferLeg(): bool
    {
        return $this->kind === self::KIND_TRANSFER || ($this->kind === self::KIND_REVERSAL && $this->counterpartAccountId !== null);
    }

    public function hasTax(): bool
    {
        return $this->vatSatang !== null || $this->whtSatang !== null;
    }

    /**
     * Canonical transfer direction "from → to" for both normal legs and legs
     * of a reversal, or null when the entry is not a transfer leg (B6).
     */
    public function transferRoute(): ?string
    {
        if ($this->counterpartAccountName === null) {
            return null;
        }

        if ($this->kind !== self::KIND_TRANSFER && $this->kind !== self::KIND_REVERSAL) {
            return null;
        }

        // Money always flows out of the account when signed is negative; this
        // holds for normal transfer legs and for reversal legs alike.
        return $this->signedSatang < 0
            ? $this->accountName.' → '.$this->counterpartAccountName
            : $this->counterpartAccountName.' → '.$this->accountName;
    }
}
