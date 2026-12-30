<div class="flex flex-col gap-6">
    <div>
        <flux:subheading size="sm">ภาพรวม · {{ $monthLabel }}</flux:subheading>
        <flux:text size="sm" class="mt-1">ยอดเงินจริงรวม</flux:text>
        <x-ds.money :satang="$totalSatang" size="hero" data-testid="money-hero" class="mt-1" />
        <flux:text size="sm" class="mt-2 text-text-secondary">ไม่รวมกระเป๋าจัดสรร</flux:text>
    </div>

    <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="lg" level="2">บัญชีเงินจริง</flux:heading>
            <flux:link href="{{ route('tenant.accounts', ['tenant' => $tenant->id]) }}">ดูบัญชีทั้งหมด</flux:link>
        </div>

        @if ($accounts === [])
            <x-ds.empty title="ยังไม่มีบัญชีเงินจริง" description="เปิดหน้าบัญชีเงินจริงเพื่อเริ่มต้น" :framed="false" />
        @else
            <div class="flex flex-col divide-y divide-border-subtle">
                @foreach ($accounts as $item)
                    <div class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0" wire:key="overview-account-{{ $item->id }}">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium {{ $item->isClosed() ? 'text-text-secondary' : '' }}">
                                {{ $item->name }}@if ($item->isClosed()) <x-ds.status>ปิดแล้ว</x-ds.status>@endif
                            </div>
                            <div class="mt-0.5 text-xs text-text-secondary">{{ $item->typeLabel() }}</div>
                        </div>
                        <x-ds.money :satang="$item->balanceSatang" :mode="$item->isClosed() ? 'closed' : 'balance'" />
                    </div>
                @endforeach
            </div>
        @endif
    </flux:card>
</div>
