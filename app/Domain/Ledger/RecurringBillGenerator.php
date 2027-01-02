<?php

namespace App\Domain\Ledger;

use App\Domain\Tenant\Tenant;
use Illuminate\Database\Connection;

/**
 * Idempotent, pure-satang monthly recurring payable generator (E02-REQ-08,
 * INV-1, INV-2, AD-13). Never casts money through float and never shares a
 * connection across tenants. A partial unique index on
 * pending_items (tenant_id, recurring_bill_id, period_year, period_month)
 * guarantees zero duplicates even under repeated or concurrent runs.
 */
final class RecurringBillGenerator
{
    public function __construct(private readonly LedgerDatabase $database) {}

    /**
     * @return array{created: int, skipped: int, active: int}
     */
    public function generate(Tenant $tenant, int $year, int $month, bool $dryRun = false): array
    {
        if ($tenant->dbPath === null || $tenant->readOnly() || $tenant->isSuspended()) {
            return ['created' => 0, 'skipped' => 0, 'active' => 0];
        }

        $connection = $this->database->connection($tenant->dbPath);

        try {
            $metaTenantId = $connection->table('tenant_meta')->where('id', 1)->value('tenant_id');
            if ($metaTenantId !== $tenant->id) {
                return ['created' => 0, 'skipped' => 0, 'active' => 0];
            }

            $run = static function (Connection $db) use ($tenant, $year, $month, $dryRun): array {
                $schedules = $db->table('recurring_schedules')
                    ->where('tenant_id', $tenant->id)
                    ->where('active', 1)
                    ->orderBy('id')
                    ->get();

                $existing = $db->table('pending_items')
                    ->where('tenant_id', $tenant->id)
                    ->where('period_year', $year)
                    ->where('period_month', $month)
                    ->whereNotNull('recurring_bill_id')
                    ->pluck('recurring_bill_id')
                    ->map(static fn ($id): int => (int) $id)
                    ->all();
                $already = array_fill_keys($existing, true);

                $created = 0;
                $skipped = 0;
                $now = now()->toIso8601String();

                foreach ($schedules as $row) {
                    $scheduleId = (int) $row->id;
                    if (isset($already[$scheduleId])) {
                        $skipped++;

                        continue;
                    }
                    if ($dryRun) {
                        $created++;

                        continue;
                    }

                    $schedule = new RecurringSchedule(
                        name: (string) $row->name,
                        amountSatang: (int) $row->amount_satang,
                        isEndOfMonth: (int) $row->is_end_of_month === 1,
                        dayOfMonth: (int) $row->day_of_month,
                        counterpartyId: $row->counterparty_id !== null ? (int) $row->counterparty_id : null,
                        active: true,
                        id: $scheduleId,
                    );

                    $inserted = $db->table('pending_items')->insertOrIgnore([
                        'tenant_id' => $tenant->id,
                        'direction' => PendingItem::DIRECTION_PAYABLE,
                        'counterparty_id' => $schedule->counterpartyId,
                        'amount_satang' => $schedule->amountSatang,
                        'settled_satang' => 0,
                        'expected_wht_satang' => null,
                        'due_date' => RecurringSchedule::dueDateFor($year, $month, $schedule->isEndOfMonth, $schedule->dayOfMonth),
                        'status' => PendingItem::STATUS_PENDING,
                        'description' => $schedule->name,
                        'reference_code' => $schedule->referenceCode($year, $month),
                        'source' => PendingItem::SOURCE_RECURRING_AUTO,
                        'recurring_bill_id' => $scheduleId,
                        'period_year' => $year,
                        'period_month' => $month,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($inserted) {
                        $created++;
                    } else {
                        $skipped++;
                    }
                }

                return ['created' => $created, 'skipped' => $skipped, 'active' => count($schedules)];
            };

            return $dryRun ? $run($connection) : $connection->transaction(fn (): array => $run($connection));
        } finally {
            $this->database->purge();
        }
    }
}
