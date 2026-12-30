<?php

namespace App\Domain\Ledger;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Value object for one tenant's monthly recurring expense schedule
 * (E02-REQ-07, AD-13). Every amount is an integer number of satang;
 * day_of_month is clamped to the target month's length, while
 * is_end_of_month always uses the last day of that month in Asia/Bangkok.
 */
final readonly class RecurringSchedule
{
    public const MAX_NAME_LENGTH = 200;

    public function __construct(
        public string $name,
        public int $amountSatang,
        public bool $isEndOfMonth,
        public int $dayOfMonth,
        public ?int $counterpartyId = null,
        public bool $active = true,
        public ?int $id = null,
    ) {}

    /**
     * Resolve a month's due date in Asia/Bangkok, clamping day 29–31 to the
     * last valid day of shorter months (Feb 28/29, Apr 30).
     */
    public static function dueDateFor(int $year, int $month, bool $isEndOfMonth, int $dayOfMonth): string
    {
        $first = DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%02d-01', $year, $month), new \DateTimeZone('Asia/Bangkok'));
        if ($first === false || (int) $first->format('Y') !== $year || (int) $first->format('n') !== $month) {
            throw new InvalidArgumentException('DATE_INVALID');
        }
        $daysInMonth = (int) $first->format('t');
        $day = $isEndOfMonth ? $daysInMonth : max(1, min($dayOfMonth, $daysInMonth));

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * First due date not before $today (Y-m-d), using the schedule's rule.
     * PO decision: the first generated period is the first due date that is
     * not earlier than the confirmation date.
     */
    public function nextDueDate(string $today): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $today, new \DateTimeZone('Asia/Bangkok'));
        if ($parsed === false || $parsed->format('Y-m-d') !== $today) {
            throw new InvalidArgumentException('DATE_INVALID');
        }

        $year = (int) $parsed->format('Y');
        $month = (int) $parsed->format('n');

        for ($step = 0; $step < 3; $step++) {
            $candidate = self::dueDateFor($year, $month, $this->isEndOfMonth, $this->dayOfMonth);
            if ($candidate >= $today) {
                return $candidate;
            }
            $month++;
            if ($month > 12) {
                $month = 1;
                $year++;
            }
        }

        throw new InvalidArgumentException('DATE_INVALID');
    }

    public function repeatLabel(): string
    {
        return $this->isEndOfMonth ? 'ทุกเดือน สิ้นเดือน' : 'ทุกเดือน วันที่ '.$this->dayOfMonth;
    }

    public function referenceCode(int $year, int $month): string
    {
        return sprintf('AUTO-%04d%02d-%04d', $year, $month, $this->id ?? 0);
    }
}
