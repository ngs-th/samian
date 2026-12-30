<?php

namespace App\Domain\Ledger;

final class PendingItem
{
    public const DIRECTION_RECEIVABLE = 'receivable';

    public const DIRECTION_PAYABLE = 'payable';

    public const DIRECTIONS = [self::DIRECTION_RECEIVABLE, self::DIRECTION_PAYABLE];

    public const STATUS_PENDING = 'pending';

    public const STATUS_PARTIALLY_SETTLED = 'partially_settled';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_CANCELLED = 'cancelled';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_RECURRING_AUTO = 'recurring_auto';

    public const SOURCES = [self::SOURCE_MANUAL, self::SOURCE_RECURRING_AUTO, 'document'];

    public function __construct(
        public readonly int $id,
        public readonly string $tenantId,
        public readonly string $direction,
        public readonly ?int $counterpartyId,
        public readonly string $counterpartyName,
        public readonly int $amountSatang,
        public readonly int $settledSatang,
        public readonly ?int $expectedWhtSatang,
        public readonly string $dueDate,
        public readonly string $status,
        public readonly string $description,
        public readonly string $referenceCode,
        public readonly ?string $source = self::SOURCE_MANUAL,
        public readonly ?int $recurringBillId = null,
        public readonly ?int $periodYear = null,
        public readonly ?int $periodMonth = null,
        public readonly ?string $createdAt = null,
        public readonly ?string $updatedAt = null,
    ) {}

    public function snapshot(): array
    {
        return [
            'id' => $this->id, 'direction' => $this->direction, 'counterparty' => $this->counterpartyId,
            'amount' => $this->amountSatang, 'remaining' => $this->remainingSatang(), 'status' => $this->status,
            'due' => $this->dueDate, 'description' => $this->description, 'reference' => $this->referenceCode,
            'expected' => $this->expectedWhtSatang,
        ];
    }

    public function remainingSatang(): int
    {
        return $this->amountSatang - $this->settledSatang;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PARTIALLY_SETTLED], true);
    }

    public function isOverdue(string $today): bool
    {
        return $this->isOpen() && $this->dueDate < $today;
    }

    public function isDueWithin7Days(string $today): bool
    {
        if (! $this->isOpen() || $this->dueDate < $today) {
            return false;
        }

        return $this->dueDate <= (new \DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d');
    }

    public function isPartiallySettled(): bool
    {
        return $this->status === self::STATUS_PARTIALLY_SETTLED;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'รอ',
            self::STATUS_PARTIALLY_SETTLED => 'ชำระบางส่วน',
            self::STATUS_SETTLED => 'ชำระแล้ว',
            self::STATUS_CANCELLED => 'ยกเลิกแล้ว',
            default => 'ไม่ทราบสถานะ',
        };
    }

    public function directionLabel(): string
    {
        return $this->direction === self::DIRECTION_RECEIVABLE ? 'รอรับ' : 'รอจ่าย';
    }
}
