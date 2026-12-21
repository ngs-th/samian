<div>
    <div class="mb-6 flex items-start justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ $meta['title'] }}</flux:heading>
            <flux:subheading size="sm" class="mt-1">{{ $tenant->badgeLabel() }}</flux:subheading>
        </div>
        <flux:button variant="primary" icon="plus" disabled>บันทึก</flux:button>
    </div>

    <livewire:shell.page-content :page-key="$pageKey" :key="'page-content-'.$pageKey" />
</div>
