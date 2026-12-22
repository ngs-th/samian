<div class="flex flex-col gap-6">
    <div>
        <flux:subheading size="sm">ภาพรวม · {{ $monthLabel }}</flux:subheading>
        <flux:text size="sm" class="mt-1">ยอดเงินจริงรวม</flux:text>
        <div data-testid="money-hero" class="money-hero mt-1 text-3xl font-semibold tracking-tight sm:text-4xl" aria-label="ยอดเงินจริงรวม {{ \App\Domain\Ledger\Satang::hero($totalSatang) }}">{{ \App\Domain\Ledger\Satang::hero($totalSatang) }}</div>
        <flux:text size="sm" class="mt-2 text-[#6b7280] dark:text-[#888888]">ไม่รวมกระเป๋าจัดสรร</flux:text>
    </div>

    <flux:card>
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg" level="2">บัญชีเงินจริง</flux:heading>
            <flux:link href="{{ route('tenant.accounts', ['tenant' => $tenant->id]) }}">ดูบัญชีทั้งหมด</flux:link>
        </div>

        @if ($accounts === [])
            <flux:text>ยังไม่มีบัญชีเงินจริง</flux:text>
        @else
            <div class="flex flex-col divide-y divide-[#ece9e4] dark:divide-[#262626]">
                @foreach ($accounts as $item)
                    <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" wire:key="overview-account-{{ $item->id }}">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium {{ $item->isClosed() ? 'text-[#6b7280] dark:text-[#888888]' : '' }}">
                                {{ $item->name }}@if ($item->isClosed()) <span class="font-normal">(ปิดแล้ว)</span>@endif
                            </div>
                            <div class="mt-0.5 text-xs text-[#6b7280] dark:text-[#888888]">{{ $item->typeLabel() }}</div>
                        </div>
                        <span class="money shrink-0 text-sm {{ $item->isClosed() ? 'text-[#6b7280] dark:text-[#888888]' : '' }}">{{ \App\Domain\Ledger\Satang::hero($item->balanceSatang) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
</div>
