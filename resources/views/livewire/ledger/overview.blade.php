<div class="min-w-0 space-y-6">
    <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
        <flux:subheading size="sm">ภาพรวม · {{ $monthLabel }}</flux:subheading>
        <flux:text size="sm" class="mt-1">ยอดเงินจริงรวม</flux:text>
        <x-ds.money :satang="$totalSatang" size="hero" data-testid="money-hero" class="mt-1" />
        <flux:text size="sm" class="mt-2 text-text-secondary">ไม่รวมกระเป๋าจัดสรร</flux:text>
    </flux:card>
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
