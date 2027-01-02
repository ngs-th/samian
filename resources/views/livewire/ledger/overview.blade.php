<div class="min-w-0 space-y-6 wrap-anywhere" data-testid="overview-surface">
    <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
        <flux:subheading size="sm">ภาพรวม · {{ $monthLabel }}</flux:subheading>
        <flux:text size="sm" class="mt-1">ยอดเงินจริงรวม</flux:text>
        <x-ds.money :satang="$totalSatang" size="hero" data-testid="money-hero" class="mt-1" />
        <flux:text size="sm" class="mt-2 text-text-secondary">ไม่รวมกระเป๋าจัดสรร</flux:text>
        @if ($summary !== null)
            <div class="mt-3 flex flex-col items-start gap-y-1 border-t border-border-subtle pt-3 text-sm text-text-secondary lg:flex-row lg:flex-wrap lg:items-center lg:gap-x-3" data-testid="overview-summary-strip">
                <span>รอรับ <x-ds.money :satang="$summary['openReceivableSatang']" mode="reference" /></span>
                <span class="hidden lg:inline" aria-hidden="true">·</span>
                <span>รอจ่าย <x-ds.money :satang="$summary['openPayableSatang']" mode="reference" /></span>
                <span class="hidden lg:inline" aria-hidden="true">·</span>
                <span class="inline-flex flex-wrap items-center gap-x-2">
                    <span>
                        VAT/WHT เดือนนี้
                        @if ($summary['monthVatSatang'] > 0 || $summary['monthWhtSatang'] > 0)
                            (VAT <x-ds.money :satang="$summary['monthVatSatang']" mode="vat" /> · WHT <x-ds.money :satang="$summary['monthWhtSatang']" mode="wht" />)
                        @endif
                    </span>
                    <flux:link class="inline-flex min-h-11 min-w-11 items-center justify-center underline lg:min-h-6 lg:min-w-0 lg:justify-start" href="{{ route('tenant.tax', ['tenant' => $tenant->id]) }}" data-testid="overview-tax-link">ดูสรุป</flux:link>
                </span>
            </div>
        @endif
    </flux:card>

    @if ($summary !== null)
        @php
            $hasUrgent = $summary['overduePayableCount'] > 0
                || $summary['overdueReceivableCount'] > 0
                || $summary['due7PayableCount'] > 0
                || $summary['due7ReceivableCount'] > 0;
            $due7Direction = $summary['due7PayableCount'] > 0 ? 'payable' : 'receivable';
        @endphp
        <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]" data-testid="overview-action-box">
            <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                <flux:heading size="lg" level="2">ต้องจัดการ</flux:heading>
                <flux:link class="inline-flex min-h-11 items-center lg:min-h-6" href="{{ route('tenant.pending', ['tenant' => $tenant->id]) }}" data-testid="overview-pending-link">ดูรายการค้างทั้งหมด</flux:link>
            </flux:card.header>
            <flux:card.body class="min-w-0">
                @if (! $hasUrgent)
                    <flux:text size="sm" class="text-text-secondary" data-testid="overview-no-urgent">ไม่มีรายการเกินกำหนดหรือครบกำหนดใน 7 วันนี้</flux:text>
                @else
                    <div class="flex flex-col divide-y divide-border-subtle">
                        @if ($summary['overduePayableCount'] > 0)
                            <div class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" data-testid="overview-overdue-payable">
                                <div class="min-w-0 text-sm">
                                    <x-ds.status>เกินกำหนด</x-ds.status>
                                    <span class="ms-1">
                                        รอจ่าย {{ $summary['overduePayableCount'] }} รายการ
                                        @if ($summary['topOverduePayable'] !== null && $summary['topOverduePayable']['counterpartyName'] !== '')
                                            · {{ $summary['topOverduePayable']['counterpartyName'] }}
                                        @endif
                                    </span>
                                    <x-ds.money :satang="$summary['overduePayableSatang']" mode="overdue" class="ms-1" />
                                </div>
                                <flux:link class="inline-flex min-h-11 min-w-11 items-center justify-center underline lg:min-h-6 lg:min-w-0 lg:justify-start" href="{{ route('tenant.pending', ['tenant' => $tenant->id, 'direction' => 'payable', 'filter' => 'overdue']) }}" data-testid="overview-overdue-payable-link">ดู</flux:link>
                            </div>
                        @endif
                        @if ($summary['overdueReceivableCount'] > 0)
                            <div class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" data-testid="overview-overdue-receivable">
                                <div class="min-w-0 text-sm">
                                    <x-ds.status>เกินกำหนด</x-ds.status>
                                    <span class="ms-1">
                                        รอรับ {{ $summary['overdueReceivableCount'] }} รายการ
                                        @if ($summary['topOverdueReceivable'] !== null && $summary['topOverdueReceivable']['counterpartyName'] !== '')
                                            · {{ $summary['topOverdueReceivable']['counterpartyName'] }}
                                        @endif
                                    </span>
                                    <x-ds.money :satang="$summary['overdueReceivableSatang']" mode="reference" class="ms-1" />
                                </div>
                                <flux:link class="inline-flex min-h-11 min-w-11 items-center justify-center underline lg:min-h-6 lg:min-w-0 lg:justify-start" href="{{ route('tenant.pending', ['tenant' => $tenant->id, 'direction' => 'receivable', 'filter' => 'overdue']) }}" data-testid="overview-overdue-receivable-link">ดู</flux:link>
                            </div>
                        @endif
                        @if ($summary['due7PayableCount'] > 0 || $summary['due7ReceivableCount'] > 0)
                            <div class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" data-testid="overview-due-7d">
                                <div class="min-w-0 text-sm">
                                    <x-ds.status>ใกล้ครบกำหนด</x-ds.status>
                                    <span class="ms-1">ครบกำหนด 7 วัน: รอจ่าย {{ $summary['due7PayableCount'] }} · รอรับ {{ $summary['due7ReceivableCount'] }}</span>
                                </div>
                                <flux:link class="inline-flex min-h-11 min-w-11 items-center justify-center underline lg:min-h-6 lg:min-w-0 lg:justify-start" href="{{ route('tenant.pending', ['tenant' => $tenant->id, 'direction' => $due7Direction, 'filter' => 'next7']) }}" data-testid="overview-due-7d-link">ดู</flux:link>
                            </div>
                        @endif
                    </div>
                @endif
            </flux:card.body>
        </flux:card>

        <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]" data-testid="overview-cashflow-card">
            <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading size="lg" level="2">กระแสเงินสด 30 วันข้างหน้า (ประมาณการ)</flux:heading>
                    <flux:text size="sm" class="mt-1 text-text-secondary" data-testid="overview-cashflow-lowest">
                        ต่ำสุด <x-ds.money :satang="$summary['forecast30']['lowestBalanceSatang']" mode="balance" /> วันที่ {{ $satang::thaiDate($summary['forecast30']['lowestDate']) }}
                    </flux:text>
                </div>
                <flux:link class="inline-flex min-h-11 items-center lg:min-h-6" href="{{ route('tenant.cashflow', ['tenant' => $tenant->id]) }}" data-testid="overview-cashflow-link">ดูรายละเอียด</flux:link>
            </flux:card.header>
            <flux:card.body class="min-w-0">
                @if ($svg30 !== null)
                    @php
                        $spokenSigned = static fn (int $v): string => ($v < 0 ? 'ติดลบ ' : '').$satang::words($v);
                        $aria30 = sprintf(
                            'กราฟเส้นประพยากรณ์กระแสเงินสด 30 วันข้างหน้า: เริ่มต้น %s สิ้นช่วง %s ต่ำสุด %s วันที่ %s',
                            $spokenSigned($summary['forecast30']['realCashSatang']),
                            $spokenSigned($summary['forecast30']['endingBalanceSatang']),
                            $spokenSigned($summary['forecast30']['lowestBalanceSatang']),
                            $satang::thaiDate($summary['forecast30']['lowestDate']),
                        );
                    @endphp
                    <svg
                        role="img"
                        aria-label="{{ $aria30 }}"
                        viewBox="0 0 {{ $svg30['width'] }} {{ $svg30['height'] }}"
                        class="h-auto w-full"
                        data-testid="overview-cashflow-svg"
                    >
                        @foreach ($svg30['gridYs'] as $gy)
                            <line x1="{{ $svg30['padLeft'] }}" y1="{{ $gy }}" x2="{{ $svg30['width'] - $svg30['padRight'] }}" y2="{{ $gy }}" class="stroke-border-subtle" stroke-width="1" />
                        @endforeach

                        @if ($svg30['zeroY'] !== null)
                            <line x1="{{ $svg30['padLeft'] }}" y1="{{ $svg30['zeroY'] }}" x2="{{ $svg30['width'] - $svg30['padRight'] }}" y2="{{ $svg30['zeroY'] }}" class="stroke-border-control" stroke-width="1" stroke-dasharray="3 3" />
                        @endif

                        @if ($svg30['polyline'] !== '')
                            <polyline
                                points="{{ $svg30['polyline'] }}"
                                class="fill-none stroke-info"
                                stroke-width="2.5"
                                stroke-dasharray="6 4"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                data-testid="overview-forecast-line"
                            />
                            <circle
                                cx="{{ $svg30['lowestX'] }}"
                                cy="{{ $svg30['lowestY'] }}"
                                r="4"
                                class="{{ $summary['forecast30']['lowestBalanceSatang'] < 0 ? 'fill-negative' : 'fill-info' }}"
                            />
                        @endif
                    </svg>
                @endif
            </flux:card.body>
        </flux:card>
    @elseif ($forecastError !== null)
        <x-ds.empty title="โหลดพยากรณ์ไม่สำเร็จ" state="error" />
    @endif

    <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]">
        <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg" level="2">บัญชีเงินจริง</flux:heading>
            <flux:link class="inline-flex min-h-11 items-center lg:min-h-6" href="{{ route('tenant.accounts', ['tenant' => $tenant->id]) }}">ดูบัญชีทั้งหมด</flux:link>
        </flux:card.header>
        <flux:card.body class="min-w-0 [--flux-bleed:var(--flux-card-px)]">
            @if ($accounts === [])
                <x-ds.empty title="ยังไม่มีบัญชีเงินจริง" description="เปิดหน้าบัญชีเงินจริงเพื่อเริ่มต้น" :framed="false" />
            @else
                <div class="flex flex-col divide-y divide-border-subtle">
                    @foreach ($accounts as $item)
                        <div class="flex flex-wrap items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" wire:key="overview-account-{{ $item->id }}">
                            <div class="min-w-0">
                                <div class="wrap-anywhere text-sm font-medium {{ $item->isClosed() ? 'text-text-secondary' : '' }}">
                                    {{ $item->name }}@if ($item->isClosed()) <x-ds.status>ปิดแล้ว</x-ds.status>@endif
                                </div>
                                <div class="mt-0.5 text-xs text-text-secondary">{{ $item->typeLabel() }}</div>
                            </div>
                            <x-ds.money :satang="$item->balanceSatang" :mode="$item->isClosed() ? 'closed' : 'balance'" />
                        </div>
                    @endforeach
                </div>
            @endif
        </flux:card.body>
    </flux:card>
</div>
