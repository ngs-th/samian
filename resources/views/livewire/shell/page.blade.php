<div @if (! $tenant->readOnly()) x-data x-on:keydown.window="if ($event.code === 'KeyN' && ! $event.repeat && ! $event.metaKey && ! $event.ctrlKey && ! $event.altKey && ! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) && ! $event.target.isContentEditable && ! document.querySelector('dialog[open]')) { $event.preventDefault(); if (!window.moneyWrites?.canOpen()) return; @if ($pageKey === 'transactions') $dispatch('record-open'); @else window.location.href = @js(route('tenant.transactions', ['tenant' => $tenant->id, 'open' => 1])); @endif }" @endif>
    <flux:breadcrumbs class="hidden! lg:flex! mb-3 min-w-0" separator="slash">
        <flux:breadcrumbs.item separator="slash" class="min-w-0 [&>div]:min-w-0"><span class="block truncate text-text-secondary" title="{{ $tenant->badgeLabel() }}">{{ $tenant->badgeLabel() }}</span></flux:breadcrumbs.item>
        <flux:breadcrumbs.item class="shrink-0"><span class="text-text-primary">{{ $meta['title'] }}</span></flux:breadcrumbs.item>
    </flux:breadcrumbs>
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <flux:heading size="xl" level="1">{{ $meta['title'] }}</flux:heading>
        </div>
        <div id="page-actions" class="flex min-w-0 flex-wrap items-center gap-2">
            @if (! $tenant->readOnly())
                @if ($pageKey === 'transactions')
                    <flux:button variant="primary" icon="plus" x-data x-on:click="$dispatch('record-open')" kbd="N" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 hidden! lg:inline-flex! [&>.text-xs]:text-on-action!" data-testid="header-record-btn">บันทึก</flux:button>
                @else
                    <flux:button variant="primary" icon="plus" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'open' => 1])" kbd="N" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 hidden! lg:inline-flex! [&>.text-xs]:text-on-action!" data-testid="header-record-btn">บันทึก</flux:button>
                @endif
            @endif
        </div>
    </div>

    <livewire:shell.page-content :page-key="$pageKey" :open="request()->query('open') === '1'" :key="'page-content-'.$pageKey" />
</div>
