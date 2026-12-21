<?php

namespace App\Domain\Ledger;

/**
 * @property-read int $id
 * @property-read string $tenant_id
 * @property-read string $name
 * @property-read string $type
 * @property-read int $balance_satang
 * @property-read int|null $credit_limit_satang
 * @property-read string $status
 */
final readonly class FinancialAccount
{
    public const TYPE_LABELS = [
        'cash' => 'เงินสด',
        'bank' => 'ธนาคาร',
        'credit_card' => 'บัตรเครดิต',
    ];

    public const TYPE_ICONS = [
        'cash' => 'banknotes',
        'bank' => 'building-library',
        'credit_card' => 'credit-card',
    ];

    public function __construct(
        public int $id,
        public string $tenantId,
        public string $name,
        public string $type,
        public int $balanceSatang,
        public ?int $creditLimitSatang,
        public string $status,
        public int $openingBalanceSatang = 0,
        public ?string $openingDate = null,
    ) {}

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? $this->type;
    }

    public function icon(): string
    {
        return self::TYPE_ICONS[$this->type] ?? 'wallet';
    }
}
