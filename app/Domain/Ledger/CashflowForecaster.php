<?php

namespace App\Domain\Ledger;

use App\Domain\Tenant\Tenant;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Connection;
use InvalidArgumentException;

/**
 * Tenant-scoped, integer-satang cashflow forecast read service (E02-REQ-10,
 * INV-1, INV-2). Decoupled from Livewire so E03 MCP tools can invoke it
 * directly. Never mutates balances or writes to the database.
 */
final class CashflowForecaster
{
    public const MAX_RANGE_DAYS = 730;

    public function __construct(
        private readonly TenantLedger $ledger,
        private readonly LedgerDatabase $database,
    ) {}

    /**
     * Forecast cashflow from $startDate through $endDate (inclusive, Y-m-d in Asia/Bangkok).
     *
     * Formula: real cash today + open receivables (net of remaining expected WHT)
     *          − open payables (net of remaining expected WHT)
     *          − ungenerated future active recurring schedules.
     *
     * @return array{
     *     startDate: string,
     *     endDate: string,
     *     today: string,
     *     realCashSatang: int,
     *     endingBalanceSatang: int,
     *     lowestBalanceSatang: int,
     *     lowestDate: string,
     *     totalInflowSatang: int,
     *     totalOutflowSatang: int,
     *     overdue: array{
     *         count: int,
     *         receivableCount: int,
     *         payableCount: int,
     *         receivableSatang: int,
     *         payableSatang: int,
     *         netSatang: int,
     *         items: list<array<string, mixed>>,
     *     },
     *     entries: list<array{
     *         key: string,
     *         date: string,
     *         label: string,
     *         referenceCode: string,
     *         source: string,
     *         sourceLabel: string,
     *         direction: string,
     *         grossRemainingSatang: int,
     *         expectedWhtSatang: int,
     *         netCashSatang: int,
     *         signedSatang: int,
     *         projectedBalanceSatang: int,
     *     }>,
     *     dailySeries: list<array{date: string, balanceSatang: int}>,
     *     weeklyBars: list<array{
     *         label: string,
     *         startDate: string,
     *         endDate: string,
     *         inflowSatang: int,
     *         outflowSatang: int,
     *         endBalanceSatang: int,
     *     }>,
     * }
     */
    public function forecast(string $startDate, string $endDate, ?Tenant $tenant = null, ?string $today = null): array
    {
        $tz = new DateTimeZone('Asia/Bangkok');
        $start = self::parseDate($startDate, $tz, 'START_DATE_INVALID');
        $end = self::parseDate($endDate, $tz, 'END_DATE_INVALID');
        $todayDate = $today !== null
            ? self::parseDate($today, $tz, 'TODAY_INVALID')
            : new DateTimeImmutable('today', $tz);
        $todayStr = $todayDate->format('Y-m-d');

        if ($start > $end) {
            throw new InvalidArgumentException('RANGE_INVALID');
        }

        $spanDays = (int) $start->diff($end)->days;
        if ($spanDays > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException('RANGE_TOO_LONG');
        }

        $tenant = $this->ledger->tenant($tenant);
        $connection = $this->database->connection((string) $tenant->dbPath);

        try {
            $snapshot = $this->loadSnapshot($connection, $tenant->id);
        } finally {
            $this->database->purge();
        }

        return $this->computeForecast($snapshot, $start, $end, $todayStr);
    }

    /**
     * Aggregated read-only summary for W-06 Overview: real cash, 30-day
     * forecast, live overdue / 7-day pending alerts, open pending totals,
     * and current-month confirmed VAT/WHT totals.
     *
     * @return array{
     *     today: string,
     *     realCashSatang: int,
     *     openReceivableSatang: int,
     *     openPayableSatang: int,
     *     overduePayableCount: int,
     *     overduePayableSatang: int,
     *     topOverduePayable: ?array{counterpartyName: string, netCashSatang: int, dueDate: string},
     *     overdueReceivableCount: int,
     *     overdueReceivableSatang: int,
     *     topOverdueReceivable: ?array{counterpartyName: string, netCashSatang: int, dueDate: string},
     *     due7PayableCount: int,
     *     due7ReceivableCount: int,
     *     monthVatSatang: int,
     *     monthWhtSatang: int,
     *     forecast30: array<string, mixed>,
     * }
     */
    public function overviewSummary(?Tenant $tenant = null, ?string $today = null): array
    {
        $tz = new DateTimeZone('Asia/Bangkok');
        $todayDate = $today !== null
            ? self::parseDate($today, $tz, 'TODAY_INVALID')
            : new DateTimeImmutable('today', $tz);
        $todayStr = $todayDate->format('Y-m-d');
        $end30 = $todayDate->modify('+30 days');
        $due7Limit = $todayDate->modify('+7 days')->format('Y-m-d');
        $monthStart = $todayDate->format('Y-m-01');
        $monthEnd = $todayDate->format('Y-m-t');

        $tenant = $this->ledger->tenant($tenant);
        $connection = $this->database->connection((string) $tenant->dbPath);

        try {
            $snapshot = $this->loadSnapshot($connection, $tenant->id);
            $monthTax = $this->loadMonthTax($connection, $tenant->id, $monthStart, $monthEnd);
        } finally {
            $this->database->purge();
        }

        $forecast30 = $this->computeForecast($snapshot, $todayDate, $end30, $todayStr);

        $openReceivableSatang = 0;
        $openPayableSatang = 0;
        $overduePayableCount = 0;
        $overduePayableSatang = 0;
        $topOverduePayable = null;
        $overdueReceivableCount = 0;
        $overdueReceivableSatang = 0;
        $topOverdueReceivable = null;
        $due7PayableCount = 0;
        $due7ReceivableCount = 0;

        foreach ($snapshot['openPending'] as $item) {
            $net = $item['netCashSatang'];
            if ($item['direction'] === PendingItem::DIRECTION_RECEIVABLE) {
                $openReceivableSatang += $net;
                if ($item['dueDate'] < $todayStr) {
                    $overdueReceivableCount++;
                    $overdueReceivableSatang += $net;
                    if ($topOverdueReceivable === null) {
                        $topOverdueReceivable = [
                            'counterpartyName' => $item['counterpartyName'],
                            'netCashSatang' => $net,
                            'dueDate' => $item['dueDate'],
                        ];
                    }
                } elseif ($item['dueDate'] <= $due7Limit) {
                    $due7ReceivableCount++;
                }
            } else {
                $openPayableSatang += $net;
                if ($item['dueDate'] < $todayStr) {
                    $overduePayableCount++;
                    $overduePayableSatang += $net;
                    if ($topOverduePayable === null) {
                        $topOverduePayable = [
                            'counterpartyName' => $item['counterpartyName'],
                            'netCashSatang' => $net,
                            'dueDate' => $item['dueDate'],
                        ];
                    }
                } elseif ($item['dueDate'] <= $due7Limit) {
                    $due7PayableCount++;
                }
            }
        }

        return [
            'today' => $todayStr,
            'realCashSatang' => $snapshot['realCashSatang'],
            'openReceivableSatang' => $openReceivableSatang,
            'openPayableSatang' => $openPayableSatang,
            'overduePayableCount' => $overduePayableCount,
            'overduePayableSatang' => $overduePayableSatang,
            'topOverduePayable' => $topOverduePayable,
            'overdueReceivableCount' => $overdueReceivableCount,
            'overdueReceivableSatang' => $overdueReceivableSatang,
            'topOverdueReceivable' => $topOverdueReceivable,
            'due7PayableCount' => $due7PayableCount,
            'due7ReceivableCount' => $due7ReceivableCount,
            'monthVatSatang' => $monthTax['vatSatang'],
            'monthWhtSatang' => $monthTax['whtSatang'],
            'forecast30' => $forecast30,
        ];
    }

    /**
     * Build SVG geometry for W-07 (weekly bars + dashed projected balance line)
     * or W-06 (30-day dashed projected balance line). Money math remains strictly
     * integer satang; only final viewport coordinates map into the SVG viewBox.
     *
     * @param  list<array{date: string, balanceSatang: int}>  $dailySeries
     * @param  list<array{label: string, startDate: string, endDate: string, inflowSatang: int, outflowSatang: int, endBalanceSatang: int}>  $weeklyBars
     * @return array<string, mixed>
     */
    public static function buildSvgGeometry(array $dailySeries, array $weeklyBars, int $width = 640, int $height = 200): array
    {
        $padLeft = 14;
        $padRight = 14;
        $padTop = 16;
        $padBottom = 28;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;

        $balances = array_column($dailySeries, 'balanceSatang');
        if ($balances === []) {
            $balances = [0];
        }

        $minBal = min($balances);
        $maxBal = max($balances);
        if ($minBal === $maxBal) {
            $pad = max(100_00, intdiv(abs($minBal), 10));
            $minBal -= $pad;
            $maxBal += $pad;
        } else {
            $extra = max(1, intdiv($maxBal - $minBal, 10));
            $minBal -= $extra;
            $maxBal += $extra;
        }
        $span = max(1, $maxBal - $minBal);

        $count = count($dailySeries);
        $points = [];
        $lowestIdx = 0;
        $lowestVal = $dailySeries[0]['balanceSatang'] ?? 0;

        foreach ($dailySeries as $idx => $pt) {
            $x = $count <= 1
                ? $padLeft + intdiv($plotW, 2)
                : (int) round($padLeft + ($idx * $plotW) / ($count - 1));
            $y = (int) round($padTop + (($maxBal - $pt['balanceSatang']) * $plotH) / $span);
            $points[] = "{$x},{$y}";
            if ($pt['balanceSatang'] < $lowestVal) {
                $lowestVal = $pt['balanceSatang'];
                $lowestIdx = $idx;
            }
        }

        $lowestX = $count <= 1
            ? $padLeft + intdiv($plotW, 2)
            : (int) round($padLeft + ($lowestIdx * $plotW) / ($count - 1));
        $lowestY = (int) round($padTop + (($maxBal - $lowestVal) * $plotH) / $span);

        $zeroY = null;
        if ($minBal < 0 && $maxBal > 0) {
            $zeroY = (int) round($padTop + ($maxBal * $plotH) / $span);
        }

        // Weekly bars occupy the bottom 45% of the plot area so they never crowd the line.
        $maxBarFlow = 0;
        foreach ($weeklyBars as $bar) {
            $maxBarFlow = max($maxBarFlow, $bar['inflowSatang'], $bar['outflowSatang']);
        }

        $barBaseY = $padTop + $plotH;
        $maxBarH = max(12, intdiv($plotH * 42, 100));
        $barCount = count($weeklyBars);
        $slotW = $barCount > 0 ? $plotW / $barCount : $plotW;
        $barW = max(4, min(18, (int) floor($slotW * 0.28)));
        $bars = [];
        $labelStep = $barCount > 8 ? (int) ceil($barCount / 6) : 1;

        foreach ($weeklyBars as $idx => $bar) {
            $centerX = (int) round($padLeft + ($idx + 0.5) * $slotW);
            $inH = $maxBarFlow > 0 && $bar['inflowSatang'] > 0
                ? max(2, (int) round(($bar['inflowSatang'] * $maxBarH) / $maxBarFlow))
                : 0;
            $outH = $maxBarFlow > 0 && $bar['outflowSatang'] > 0
                ? max(2, (int) round(($bar['outflowSatang'] * $maxBarH) / $maxBarFlow))
                : 0;

            $bars[] = [
                'label' => $bar['label'],
                'showLabel' => ($idx % $labelStep === 0) || ($idx === $barCount - 1),
                'labelX' => $centerX,
                'inX' => $centerX - $barW - 1,
                'inY' => $barBaseY - $inH,
                'inH' => $inH,
                'outX' => $centerX + 1,
                'outY' => $barBaseY - $outH,
                'outH' => $outH,
                'barW' => $barW,
            ];
        }

        return [
            'width' => $width,
            'height' => $height,
            'padLeft' => $padLeft,
            'padRight' => $padRight,
            'padTop' => $padTop,
            'barBaseY' => $barBaseY,
            'gridYs' => [
                $padTop,
                $padTop + intdiv($plotH, 2),
                $barBaseY,
            ],
            'zeroY' => $zeroY,
            'polyline' => implode(' ', $points),
            'lowestX' => $lowestX,
            'lowestY' => $lowestY,
            'bars' => $bars,
        ];
    }

    /**
     * @return array{
     *     realCashSatang: int,
     *     openPending: list<array<string, mixed>>,
     *     generatedRecurringCycles: array<string, true>,
     *     activeSchedules: list<RecurringSchedule>,
     * }
     */
    private function loadSnapshot(Connection $db, string $tenantId): array
    {
        $schema = $db->getSchemaBuilder();

        if ($schema->hasTable('tenant_meta')) {
            $metaTenantId = $db->table('tenant_meta')->where('id', 1)->value('tenant_id');
            if ($metaTenantId !== null && $metaTenantId !== $tenantId) {
                return [
                    'realCashSatang' => 0,
                    'openPending' => [],
                    'generatedRecurringCycles' => [],
                    'activeSchedules' => [],
                ];
            }
        }

        // Real cash anchor: active real accounts only (strictly excludes closed accounts & allocation buckets).
        $realCashSatang = 0;
        if ($schema->hasTable('financial_accounts')) {
            $realCashSatang = (int) $db->table('financial_accounts')
                ->where('tenant_id', $tenantId)
                ->where('status', 'active')
                ->sum('balance_satang');
        }

        // Confirmed WHT already withheld per pending item (prevents double-deducting expected_wht_satang).
        $withheldByItem = [];
        if ($schema->hasTable('pending_settlements')) {
            $whtRows = $db->table('pending_settlements')
                ->where('tenant_id', $tenantId)
                ->where('status', 'confirmed')
                ->selectRaw('pending_item_id, COALESCE(SUM(wht_satang), 0) as withheld_satang')
                ->groupBy('pending_item_id')
                ->get();
            foreach ($whtRows as $row) {
                $withheldByItem[(int) $row->pending_item_id] = (int) $row->withheld_satang;
            }
        }

        $openPending = [];
        $generatedRecurringCycles = [];

        if ($schema->hasTable('pending_items')) {
            $pendingRows = $db->table('pending_items as p')
                ->where('p.tenant_id', $tenantId)
                ->whereIn('p.status', [PendingItem::STATUS_PENDING, PendingItem::STATUS_PARTIALLY_SETTLED])
                ->leftJoin('counterparties as c', fn ($join) => $join
                    ->on('c.id', '=', 'p.counterparty_id')
                    ->on('c.tenant_id', '=', 'p.tenant_id'))
                ->select('p.*', 'c.name as counterparty_name')
                ->orderBy('p.due_date')
                ->orderBy('p.id')
                ->get();

            foreach ($pendingRows as $row) {
                $id = (int) $row->id;
                $remaining = max(0, (int) $row->amount_satang - (int) $row->settled_satang);
                $expectedWhtTotal = $row->expected_wht_satang !== null ? (int) $row->expected_wht_satang : 0;
                $alreadyWithheld = $withheldByItem[$id] ?? 0;
                $expectedWhtRemaining = max(0, $expectedWhtTotal - $alreadyWithheld);
                $netCash = max(0, $remaining - $expectedWhtRemaining);

                $openPending[] = [
                    'id' => $id,
                    'direction' => (string) $row->direction,
                    'counterpartyName' => (string) ($row->counterparty_name ?? ''),
                    'description' => (string) $row->description,
                    'referenceCode' => (string) ($row->reference_code ?? ''),
                    'dueDate' => (string) $row->due_date,
                    'source' => $row->source !== null ? (string) $row->source : PendingItem::SOURCE_MANUAL,
                    'grossRemainingSatang' => $remaining,
                    'expectedWhtSatang' => min($remaining, $expectedWhtRemaining),
                    'netCashSatang' => $netCash,
                ];
            }

            // Track all non-cancelled recurring cycles (pending, partially_settled, settled)
            // so CashflowForecaster never double-counts a schedule already materialized into pending_items.
            $cycleRows = $db->table('pending_items')
                ->where('tenant_id', $tenantId)
                ->whereNotNull('recurring_bill_id')
                ->whereNotNull('period_year')
                ->whereNotNull('period_month')
                ->where('status', '!=', PendingItem::STATUS_CANCELLED)
                ->select('recurring_bill_id', 'period_year', 'period_month')
                ->get();

            foreach ($cycleRows as $row) {
                $key = ((int) $row->recurring_bill_id).':'.((int) $row->period_year).':'.((int) $row->period_month);
                $generatedRecurringCycles[$key] = true;
            }
        }

        $activeSchedules = [];
        if ($schema->hasTable('recurring_schedules')) {
            $scheduleRows = $db->table('recurring_schedules')
                ->where('tenant_id', $tenantId)
                ->where('active', 1)
                ->orderBy('id')
                ->get();

            foreach ($scheduleRows as $row) {
                $activeSchedules[] = new RecurringSchedule(
                    name: (string) $row->name,
                    amountSatang: (int) $row->amount_satang,
                    isEndOfMonth: (int) $row->is_end_of_month === 1,
                    dayOfMonth: (int) $row->day_of_month,
                    counterpartyId: $row->counterparty_id !== null ? (int) $row->counterparty_id : null,
                    active: true,
                    id: (int) $row->id,
                );
            }
        }

        return [
            'realCashSatang' => $realCashSatang,
            'openPending' => $openPending,
            'generatedRecurringCycles' => $generatedRecurringCycles,
            'activeSchedules' => $activeSchedules,
        ];
    }

    /**
     * @return array{vatSatang: int, whtSatang: int}
     */
    private function loadMonthTax(Connection $db, string $tenantId, string $monthStart, string $monthEnd): array
    {
        if (! $db->getSchemaBuilder()->hasTable('ledger_transactions')) {
            return ['vatSatang' => 0, 'whtSatang' => 0];
        }

        $row = $db->table('ledger_transactions')
            ->where('tenant_id', $tenantId)
            ->where('status', 'confirmed')
            ->whereBetween('effective_date', [$monthStart, $monthEnd])
            ->selectRaw('COALESCE(SUM(vat_satang), 0) as vat_total, COALESCE(SUM(wht_satang), 0) as wht_total')
            ->first();

        return [
            'vatSatang' => (int) ($row->vat_total ?? 0),
            'whtSatang' => (int) ($row->wht_total ?? 0),
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function computeForecast(array $snapshot, DateTimeImmutable $start, DateTimeImmutable $end, string $todayStr): array
    {
        $startStr = $start->format('Y-m-d');
        $endStr = $end->format('Y-m-d');
        $realCash = (int) $snapshot['realCashSatang'];

        $overdueItems = [];
        $overdueReceivableCount = 0;
        $overduePayableCount = 0;
        $overdueReceivableSatang = 0;
        $overduePayableSatang = 0;

        $rawEntries = [];

        foreach ($snapshot['openPending'] as $item) {
            $isReceivable = $item['direction'] === PendingItem::DIRECTION_RECEIVABLE;
            $signed = $isReceivable ? $item['netCashSatang'] : -$item['netCashSatang'];

            if ($item['dueDate'] < $todayStr) {
                $overdueItems[] = $item;
                if ($isReceivable) {
                    $overdueReceivableCount++;
                    $overdueReceivableSatang += $item['netCashSatang'];
                } else {
                    $overduePayableCount++;
                    $overduePayableSatang += $item['netCashSatang'];
                }
            }

            if ($item['dueDate'] >= $startStr && $item['dueDate'] <= $endStr) {
                if ($item['source'] === PendingItem::SOURCE_RECURRING_AUTO && $item['description'] !== '') {
                    $label = $item['description'];
                } else {
                    $labelParts = array_values(array_filter([
                        $item['referenceCode'] !== '' ? $item['referenceCode'] : null,
                        $item['counterpartyName'] !== '' ? $item['counterpartyName'] : null,
                        $item['description'] !== '' ? $item['description'] : null,
                    ]));
                    $label = $labelParts !== []
                        ? implode(' · ', array_slice($labelParts, 0, 2))
                        : ($isReceivable ? 'รายการรอรับ' : 'รายการรอจ่าย');
                }

                $sourceLabel = $item['source'] === PendingItem::SOURCE_RECURRING_AUTO
                    ? 'ประจำ'
                    : ($isReceivable ? 'รอรับ' : 'รอจ่าย');

                $rawEntries[] = [
                    'key' => 'pending-'.$item['id'],
                    'date' => $item['dueDate'],
                    'label' => $label,
                    'referenceCode' => $item['referenceCode'],
                    'source' => $item['source'] === PendingItem::SOURCE_RECURRING_AUTO ? 'recurring' : $item['direction'],
                    'sourceLabel' => $sourceLabel,
                    'direction' => $item['direction'],
                    'grossRemainingSatang' => $item['grossRemainingSatang'],
                    'expectedWhtSatang' => $item['expectedWhtSatang'],
                    'netCashSatang' => $item['netCashSatang'],
                    'signedSatang' => $signed,
                    'sortTie' => '0-'.str_pad((string) $item['id'], 10, '0', STR_PAD_LEFT),
                ];
            }
        }

        // Project ungenerated active recurring schedules within [max($startStr, $todayStr), $endStr].
        $recurringFloor = $startStr >= $todayStr ? $startStr : $todayStr;
        if ($recurringFloor <= $endStr && $snapshot['activeSchedules'] !== []) {
            $cursorYear = (int) substr($recurringFloor, 0, 4);
            $cursorMonth = (int) substr($recurringFloor, 5, 2);
            $endYear = (int) $end->format('Y');
            $endMonth = (int) $end->format('n');

            while ($cursorYear < $endYear || ($cursorYear === $endYear && $cursorMonth <= $endMonth)) {
                foreach ($snapshot['activeSchedules'] as $schedule) {
                    $cycleKey = ($schedule->id ?? 0).':'.$cursorYear.':'.$cursorMonth;
                    if (isset($snapshot['generatedRecurringCycles'][$cycleKey])) {
                        continue;
                    }

                    $dueDate = RecurringSchedule::dueDateFor(
                        $cursorYear,
                        $cursorMonth,
                        $schedule->isEndOfMonth,
                        $schedule->dayOfMonth,
                    );

                    if ($dueDate < $recurringFloor || $dueDate > $endStr) {
                        continue;
                    }

                    $rawEntries[] = [
                        'key' => sprintf('recurring-%d-%04d%02d', $schedule->id ?? 0, $cursorYear, $cursorMonth),
                        'date' => $dueDate,
                        'label' => $schedule->name,
                        'referenceCode' => '',
                        'source' => 'recurring',
                        'sourceLabel' => 'ประจำ',
                        'direction' => PendingItem::DIRECTION_PAYABLE,
                        'grossRemainingSatang' => $schedule->amountSatang,
                        'expectedWhtSatang' => 0,
                        'netCashSatang' => $schedule->amountSatang,
                        'signedSatang' => -$schedule->amountSatang,
                        'sortTie' => sprintf('1-%04d%02d-%010d', $cursorYear, $cursorMonth, $schedule->id ?? 0),
                    ];
                }

                $cursorMonth++;
                if ($cursorMonth > 12) {
                    $cursorMonth = 1;
                    $cursorYear++;
                }
            }
        }

        // Chronological order; outflows before inflows on the same date so intraday dips show honestly.
        usort($rawEntries, static function (array $a, array $b): int {
            return [$a['date'], $a['signedSatang'] >= 0 ? 1 : 0, $a['sortTie']]
                <=> [$b['date'], $b['signedSatang'] >= 0 ? 1 : 0, $b['sortTie']];
        });

        $running = $realCash;
        $totalInflow = 0;
        $totalOutflow = 0;
        $entries = [];
        $dailyDelta = [];
        $dailyInflow = [];
        $dailyOutflow = [];

        foreach ($rawEntries as $entry) {
            $running += $entry['signedSatang'];
            if ($entry['signedSatang'] >= 0) {
                $totalInflow += $entry['signedSatang'];
                $dailyInflow[$entry['date']] = ($dailyInflow[$entry['date']] ?? 0) + $entry['signedSatang'];
            } else {
                $totalOutflow += -$entry['signedSatang'];
                $dailyOutflow[$entry['date']] = ($dailyOutflow[$entry['date']] ?? 0) + (-$entry['signedSatang']);
            }
            $dailyDelta[$entry['date']] = ($dailyDelta[$entry['date']] ?? 0) + $entry['signedSatang'];

            unset($entry['sortTie']);
            $entry['projectedBalanceSatang'] = $running;
            $entries[] = $entry;
        }

        // Daily balance series and lowest projected point across [start, end].
        $dailySeries = [];
        $dayRunning = $realCash;
        $lowestBalance = $realCash;
        $lowestDate = $startStr;

        $cursor = $start;
        while ($cursor <= $end) {
            $d = $cursor->format('Y-m-d');
            if (isset($dailyDelta[$d])) {
                $dayRunning += $dailyDelta[$d];
            }
            $dailySeries[] = [
                'date' => $d,
                'balanceSatang' => $dayRunning,
            ];
            if ($dayRunning < $lowestBalance) {
                $lowestBalance = $dayRunning;
                $lowestDate = $d;
            }
            $cursor = $cursor->modify('+1 day');
        }

        // Weekly inflow/outflow buckets (grouped in 7-day spans; widen bucket size only if range > 16 weeks).
        $totalDays = count($dailySeries);
        $bucketDays = $totalDays > 112 ? (int) ceil($totalDays / 12) : 7;
        $weeklyBars = [];

        for ($offset = 0; $offset < $totalDays; $offset += $bucketDays) {
            $slice = array_slice($dailySeries, $offset, $bucketDays);
            $bStart = $slice[0]['date'];
            $bEnd = $slice[count($slice) - 1]['date'];
            $inSum = 0;
            $outSum = 0;
            foreach ($slice as $day) {
                $inSum += $dailyInflow[$day['date']] ?? 0;
                $outSum += $dailyOutflow[$day['date']] ?? 0;
            }

            $weeklyBars[] = [
                'label' => self::shortThaiDayMonth($bStart),
                'startDate' => $bStart,
                'endDate' => $bEnd,
                'inflowSatang' => $inSum,
                'outflowSatang' => $outSum,
                'endBalanceSatang' => $slice[count($slice) - 1]['balanceSatang'],
            ];
        }

        return [
            'startDate' => $startStr,
            'endDate' => $endStr,
            'today' => $todayStr,
            'realCashSatang' => $realCash,
            'endingBalanceSatang' => $running,
            'lowestBalanceSatang' => $lowestBalance,
            'lowestDate' => $lowestDate,
            'totalInflowSatang' => $totalInflow,
            'totalOutflowSatang' => $totalOutflow,
            'overdue' => [
                'count' => count($overdueItems),
                'receivableCount' => $overdueReceivableCount,
                'payableCount' => $overduePayableCount,
                'receivableSatang' => $overdueReceivableSatang,
                'payableSatang' => $overduePayableSatang,
                'netSatang' => $overdueReceivableSatang - $overduePayableSatang,
                'items' => $overdueItems,
            ],
            'entries' => $entries,
            'dailySeries' => $dailySeries,
            'weeklyBars' => $weeklyBars,
        ];
    }

    private static function parseDate(string $date, DateTimeZone $tz, string $reason): DateTimeImmutable
    {
        $trimmed = trim($date);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed, $tz);
        if ($parsed === false || $parsed->format('Y-m-d') !== $trimmed) {
            throw new InvalidArgumentException($reason);
        }

        return $parsed;
    }

    private static function shortThaiDayMonth(string $isoDate): string
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $isoDate);
        if ($parsed === false) {
            return $isoDate;
        }
        $months = [1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'];

        return $parsed->format('j').' '.$months[(int) $parsed->format('n')];
    }
}
