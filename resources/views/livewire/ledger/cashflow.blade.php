<div class="min-w-0 space-y-6 wrap-anywhere" data-testid="cashflow-surface">
    <flux:callout data-info icon="information-circle" class="rounded! shadow-none!" data-testid="cashflow-disclaimer">
        <flux:callout.heading>ประมาณการกระแสเงินสด (แยกจากยอดเงินจริง)</flux:callout.heading>
        <flux:callout.text>ประมาณการ = ยอดเงินจริงวันนี้ + รอรับ − รอจ่าย − รายจ่ายประจำ (คิดยอดเงินสดสุทธิหลังหัก WHT ที่คาดว่าจะถูกหัก ไม่เปลี่ยนแปลงยอดเงินจริง)</flux:callout.text>
    </flux:callout>

    <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
        <div class="flex min-w-0 flex-col gap-4">
            <x-ds.field filter control="radio" wire:model.live="range" variant="pills" label="ช่วงเวลาพยากรณ์" data-testid="cashflow-range-tabs">
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8 data-checked:underline" value="30d" label="30 วัน" data-testid="cashflow-range-30d" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8 data-checked:underline" value="90d" label="90 วัน" data-testid="cashflow-range-90d" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8 data-checked:underline" value="custom" label="กำหนดเอง" data-testid="cashflow-range-custom" />
            </x-ds.field>

            @if ($range === 'custom')
                <div class="grid min-w-0 grid-cols-1 gap-3 lg:grid-cols-2" data-testid="cashflow-custom-dates">
                    <x-ds.field type="date" wire:model.live="start_date" name="start_date" label="ตั้งแต่" data-testid="cashflow-start-date" />
                    <x-ds.field type="date" wire:model.live="end_date" name="end_date" label="ถึง" data-testid="cashflow-end-date" />
                </div>
            @endif

            <flux:error name="range" data-testid="cashflow-range-error" />
        </div>
    </flux:card>

    <div wire:loading.delay wire:target="range,start_date,end_date">
        <span role="status" class="text-sm text-text-secondary">กำลังคำนวณพยากรณ์กระแสเงินสด…</span>
        <flux:skeleton.group animate="pulse"><flux:skeleton.line /><flux:skeleton.line /></flux:skeleton.group>
    </div>

    @if ($readError !== null)
        <x-ds.empty title="โหลดพยากรณ์ไม่สำเร็จ" data-testid="cashflow-error" button-id="cashflow-retry" state="error" />
    @elseif ($forecast !== null)
        @if ($forecast['overdue']['count'] > 0)
            <flux:callout data-danger icon="exclamation-triangle" class="rounded! shadow-none!" data-testid="cashflow-overdue-callout">
                <flux:callout.heading>มีรายการค้างเกินกำหนด {{ $forecast['overdue']['count'] }} รายการ (ก่อนวันนี้)</flux:callout.heading>
                <flux:callout.text>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        @if ($forecast['overdue']['payableCount'] > 0)
                            <span>รอจ่ายเกินกำหนด {{ $forecast['overdue']['payableCount'] }} รายการ <x-ds.money :satang="$forecast['overdue']['payableSatang']" mode="overdue" /></span>
                            <flux:link class="inline-flex min-h-11 items-center underline lg:min-h-6" href="{{ route('tenant.pending', ['tenant' => $tenant->id, 'direction' => 'payable', 'filter' => 'overdue']) }}" data-testid="cashflow-overdue-payable-link">ดูรอจ่ายเกินกำหนด</flux:link>
                        @endif
                        @if ($forecast['overdue']['receivableCount'] > 0)
                            <span>รอรับเกินกำหนด {{ $forecast['overdue']['receivableCount'] }} รายการ <x-ds.money :satang="$forecast['overdue']['receivableSatang']" mode="reference" /></span>
                            <flux:link class="inline-flex min-h-11 items-center underline lg:min-h-6" href="{{ route('tenant.pending', ['tenant' => $tenant->id, 'direction' => 'receivable', 'filter' => 'overdue']) }}" data-testid="cashflow-overdue-receivable-link">ดูรอรับเกินกำหนด</flux:link>
                        @endif
                    </div>
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="grid min-w-0 grid-cols-1 gap-3 lg:grid-cols-3" data-testid="cashflow-summary-strip">
            <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
                <flux:text size="sm" class="text-text-secondary">ยอดเงินจริงวันนี้</flux:text>
                <x-ds.money :satang="$forecast['realCashSatang']" size="stat" data-testid="cashflow-real-cash" class="mt-1" />
                <flux:text size="sm" class="mt-1 text-text-secondary">ไม่รวมกระเป๋าจัดสรร</flux:text>
            </flux:card>
            <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
                <flux:text size="sm" class="text-text-secondary">ยอดคาดการณ์สิ้นช่วง</flux:text>
                <x-ds.money :satang="$forecast['endingBalanceSatang']" size="stat" mode="balance" data-testid="cashflow-ending-balance" class="mt-1" />
                <flux:text size="sm" class="mt-1 text-text-secondary">{{ $rangeLabel }}</flux:text>
            </flux:card>
            <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
                <flux:text size="sm" class="text-text-secondary">ต่ำสุดในช่วงนี้</flux:text>
                <x-ds.money :satang="$forecast['lowestBalanceSatang']" size="stat" mode="balance" data-testid="cashflow-lowest-balance" class="mt-1" />
                <flux:text size="sm" class="mt-1 text-text-secondary">วันที่ {{ $satang::thaiDate($forecast['lowestDate']) }}</flux:text>
            </flux:card>
        </div>

        <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]" data-testid="cashflow-chart-card">
            <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading size="lg" level="2">กราฟกระแสเงินสดคาดการณ์</flux:heading>
                    <flux:text size="sm" class="mt-1 text-text-secondary" data-testid="cashflow-lowest-summary">
                        ต่ำสุด <x-ds.money :satang="$forecast['lowestBalanceSatang']" mode="balance" /> วันที่ {{ $satang::thaiDate($forecast['lowestDate']) }}
                    </flux:text>
                </div>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-text-secondary">
                    <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2.5 w-2.5 rounded bg-positive" aria-hidden="true"></span>รับเข้ารายสัปดาห์</span>
                    <span class="inline-flex items-center gap-1.5"><span class="inline-block h-2.5 w-2.5 rounded bg-negative" aria-hidden="true"></span>จ่ายออกรายสัปดาห์</span>
                    <span class="inline-flex items-center gap-1.5"><span class="inline-block w-4 border-t-2 border-dashed border-info" aria-hidden="true"></span>ยอดคาดการณ์</span>
                </div>
            </flux:card.header>
            <flux:card.body class="min-w-0">
                @if ($svg !== null)
                    @php
                        $spokenSigned = static fn (int $v): string => ($v < 0 ? 'ติดลบ ' : '').$satang::words($v);
                        $ariaChart = sprintf(
                            'กราฟกระแสเงินสดคาดการณ์ %s: ยอดเงินจริงเริ่มต้น %s ยอดคาดการณ์สิ้นช่วง %s ต่ำสุด %s วันที่ %s',
                            $rangeLabel,
                            $spokenSigned($forecast['realCashSatang']),
                            $spokenSigned($forecast['endingBalanceSatang']),
                            $spokenSigned($forecast['lowestBalanceSatang']),
                            $satang::thaiDate($forecast['lowestDate']),
                        );
                    @endphp
                    <svg
                        role="img"
                        aria-label="{{ $ariaChart }}"
                        viewBox="0 0 {{ $svg['width'] }} {{ $svg['height'] }}"
                        class="h-auto w-full"
                        data-testid="cashflow-chart-svg"
                    >
                        @foreach ($svg['gridYs'] as $gy)
                            <line x1="{{ $svg['padLeft'] }}" y1="{{ $gy }}" x2="{{ $svg['width'] - $svg['padRight'] }}" y2="{{ $gy }}" class="stroke-border-subtle" stroke-width="1" />
                        @endforeach

                        @if ($svg['zeroY'] !== null)
                            <line x1="{{ $svg['padLeft'] }}" y1="{{ $svg['zeroY'] }}" x2="{{ $svg['width'] - $svg['padRight'] }}" y2="{{ $svg['zeroY'] }}" class="stroke-border-control" stroke-width="1" stroke-dasharray="3 3" />
                        @endif

                        @foreach ($svg['bars'] as $bar)
                            @if ($bar['inH'] > 0)
                                <rect x="{{ $bar['inX'] }}" y="{{ $bar['inY'] }}" width="{{ $bar['barW'] }}" height="{{ $bar['inH'] }}" rx="2" class="fill-positive" />
                            @endif
                            @if ($bar['outH'] > 0)
                                <rect x="{{ $bar['outX'] }}" y="{{ $bar['outY'] }}" width="{{ $bar['barW'] }}" height="{{ $bar['outH'] }}" rx="2" class="fill-negative" />
                            @endif
                            @if ($bar['showLabel'])
                                <text x="{{ $bar['labelX'] }}" y="{{ $svg['height'] - 6 }}" text-anchor="middle" class="fill-text-secondary text-xs">{{ $bar['label'] }}</text>
                            @endif
                        @endforeach

                        @if ($svg['polyline'] !== '')
                            <polyline
                                points="{{ $svg['polyline'] }}"
                                class="fill-none stroke-info"
                                stroke-width="2.5"
                                stroke-dasharray="6 4"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                data-testid="cashflow-forecast-line"
                            />
                            <circle
                                cx="{{ $svg['lowestX'] }}"
                                cy="{{ $svg['lowestY'] }}"
                                r="4"
                                class="{{ $forecast['lowestBalanceSatang'] < 0 ? 'fill-negative' : 'fill-info' }}"
                            />
                        @endif
                    </svg>
                @endif
            </flux:card.body>
        </flux:card>

        <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]">
            <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2">รายการคาดการณ์ตามลำดับเวลา</flux:heading>
                <flux:text size="sm" class="text-text-secondary">{{ count($forecast['entries']) }} รายการ</flux:text>
            </flux:card.header>
            <flux:card.body class="min-w-0 [--flux-bleed:var(--flux-card-px)]">
                @if ($forecast['entries'] === [])
                    <x-ds.empty :framed="false" title="ไม่มีรายการคาดการณ์ในช่วงเวลานี้" description="ยอดคาดการณ์ยังคงเท่ากับยอดเงินจริงวันนี้" data-testid="cashflow-empty" />
                @else
                    <flux:table bleed class="w-full whitespace-normal! wrap-anywhere [&_td]:whitespace-normal! [&_th]:whitespace-normal!" data-testid="cashflow-table">
                        <flux:table.columns>
                            <flux:table.column class="hidden lg:table-cell">วันที่</flux:table.column>
                            <flux:table.column>รายการ</flux:table.column>
                            <flux:table.column class="hidden lg:table-cell">ที่มา</flux:table.column>
                            <flux:table.column align="end" class="hidden lg:table-cell">ยอด</flux:table.column>
                            <flux:table.column align="end" class="hidden lg:table-cell">ยอดคาดการณ์</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($forecast['entries'] as $row)
                                <flux:table.row wire:key="cf-row-{{ $row['key'] }}" data-testid="cashflow-row-{{ $row['key'] }}">
                                    <flux:table.cell class="hidden lg:table-cell">{{ $satang::thaiDate($row['date']) }}</flux:table.cell>
                                    <flux:table.cell variant="strong">
                                        <div class="min-w-0 wrap-anywhere">{{ $row['label'] }}</div>
                                        @if ($row['expectedWhtSatang'] > 0)
                                            <div class="mt-0.5 text-xs text-text-secondary">
                                                สุทธิหลังหัก WHT คาดการณ์ <x-ds.money :satang="$row['expectedWhtSatang']" mode="wht" />
                                            </div>
                                        @endif
                                        <div class="mt-0.5 text-sm text-text-secondary lg:hidden">
                                            {{ $satang::thaiDate($row['date']) }} · <x-ds.status inset="top bottom">{{ $row['sourceLabel'] }}</x-ds.status>
                                        </div>
                                        <dl class="mt-2 flex flex-col gap-1 text-sm lg:hidden">
                                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                                <dt class="text-text-secondary">{{ $row['signedSatang'] >= 0 ? 'ยอดรับ' : 'ยอดจ่าย' }}</dt>
                                                <dd class="min-w-0 text-end"><x-ds.money :satang="abs($row['signedSatang'])" :mode="$row['signedSatang'] >= 0 ? 'income' : 'expense'" /></dd>
                                            </div>
                                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                                <dt class="text-text-secondary">คาดว่าเหลือ</dt>
                                                <dd class="min-w-0 text-end"><x-ds.money :satang="$row['projectedBalanceSatang']" mode="balance" /></dd>
                                            </div>
                                        </dl>
                                    </flux:table.cell>
                                    <flux:table.cell class="hidden lg:table-cell"><x-ds.status inset="top bottom">{{ $row['sourceLabel'] }}</x-ds.status></flux:table.cell>
                                    <flux:table.cell align="end" class="hidden lg:table-cell">
                                        <x-ds.money :satang="abs($row['signedSatang'])" :mode="$row['signedSatang'] >= 0 ? 'income' : 'expense'" />
                                    </flux:table.cell>
                                    <flux:table.cell align="end" class="hidden lg:table-cell">
                                        <x-ds.money :satang="$row['projectedBalanceSatang']" mode="balance" />
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </flux:card.body>
        </flux:card>
    @endif
</div>
