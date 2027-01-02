<div>
    @if ($pageKey === 'accounts')
        <livewire:ledger.accounts />
    @elseif ($pageKey === 'counterparties')
        <livewire:ledger.counterparties />
    @elseif ($pageKey === 'allocations')
        <livewire:ledger.allocations />
    @elseif ($pageKey === 'overview')
        <livewire:ledger.overview />
    @elseif ($pageKey === 'settings')
        <livewire:ledger.settings />
    @elseif ($pageKey === 'cashflow')
        <livewire:ledger.cashflow />
    @elseif ($pageKey === 'pending')
        <livewire:ledger.pending />
    @elseif ($pageKey === 'recurring')
        <livewire:ledger.recurring />
    @elseif ($pageKey === 'transactions')
        <livewire:ledger.transactions :open="$open" />
    @else
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
            <div class="flex flex-col gap-3">
                <flux:heading size="lg" level="2">{{ $meta['title'] }}</flux:heading>
                <flux:text>{{ $meta['description'] }}</flux:text>
                <flux:subheading size="sm">โครงหน้านี้จะเชื่อมข้อมูลจริงในรอบถัดไป</flux:subheading>
            </div>
        </flux:card>
    @endif
</div>
