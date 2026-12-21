<div>
    <div class="mb-6 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ $meta['title'] }}</flux:heading>
            <flux:subheading size="sm" class="mt-1">{{ $tenant->badgeLabel() }}</flux:subheading>
        </div>
        @if (! $tenant->readOnly())
            @if ($pageKey === 'transactions')
                <flux:button variant="primary" icon="plus" x-data x-on:click="$dispatch('record-open')" kbd="N" data-testid="header-record-btn">บันทึก</flux:button>
            @else
                <flux:button variant="primary" icon="plus" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'open' => 1])" kbd="N" data-testid="header-record-btn">บันทึก</flux:button>
            @endif
        @endif
    </div>

    <livewire:shell.page-content :page-key="$pageKey" :key="'page-content-'.$pageKey" />
</div>
