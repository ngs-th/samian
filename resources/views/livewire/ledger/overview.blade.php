<div class="flex flex-col gap-6">
    <div>
        <flux:subheading size="sm">ภาพรวม · {{ $monthLabel }}</flux:subheading>
        <flux:text size="sm" class="mt-1">ยอดเงินจริงรวม</flux:text>
        <div data-testid="money-hero" class="money-hero mt-1 text-money-hero font-medium tracking-tight sm:text-money-hero-wide" aria-label="ยอดเงินจริงรวม {{ \App\Domain\Ledger\Satang::hero($totalSatang) }}">{{ \App\Domain\Ledger\Satang::hero($totalSatang) }}</div>
        <flux:text size="sm" class="mt-2 text-text-secondary">ไม่รวมกระเป๋าจัดสรร</flux:text>
    </div>

    <flux:card class="dark:bg-surface-raised!">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg" level="2">บัญชีเงินจริง</flux:heading>
            <flux:link href="{{ route('tenant.accounts', ['tenant' => $tenant->id]) }}">ดูบัญชีทั้งหมด</flux:link>
        </div>

        @if ($accounts === [])
            <flux:text>ยังไม่มีบัญชีเงินจริง</flux:text>
        @else
            <div class="flex flex-col divide-y divide-border-subtle">
                @foreach ($accounts as $item)
                    <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" wire:key="overview-account-{{ $item->id }}">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium {{ $item->isClosed() ? 'text-text-secondary' : '' }}">
                                {{ $item->name }}@if ($item->isClosed()) <span class="font-normal">(ปิดแล้ว)</span>@endif
                            </div>
                            <div class="mt-0.5 text-xs text-text-secondary">{{ $item->typeLabel() }}</div>
                        </div>
                        <span class="money shrink-0 text-sm {{ $item->isClosed() ? 'text-text-secondary' : '' }}">{{ \App\Domain\Ledger\Satang::hero($item->balanceSatang) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
</div>
