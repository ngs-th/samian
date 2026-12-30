@php
    $currentBadge = $tenant instanceof \App\Domain\Tenant\Tenant ? $tenant->badgeLabel() : '';
    $isPersonal = $tenant instanceof \App\Domain\Tenant\Tenant && $tenant->isPersonal();
@endphp

@if ($view === 'desktop')
    <flux:dropdown position="bottom" align="start" class="w-full min-w-0" data-testid="ws-desktop-dropdown">
        <flux:button
            variant="outline"
            class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 h-auto min-h-11 w-full min-w-0 justify-between border-border-control! bg-surface-raised px-3 py-1.5 font-normal"
            aria-label="บัญชีที่ใช้อยู่ {{ $currentBadge }} เปิดเมนูสลับบัญชี"
            data-testid="ws-desktop-trigger"
        >
            <span class="flex min-w-0 flex-1 items-center gap-2 text-start">
                <span class="inline-block size-2 shrink-0 rounded-full" style="background-color: {{ $tenant?->accentColor() }}" aria-hidden="true"></span>
                <span class="min-w-0 truncate font-medium">{{ $currentBadge }}</span>
            </span>
            <flux:icon name="chevron-down" variant="micro" class="size-3.5 shrink-0" aria-hidden="true" />
        </flux:button>

        <flux:menu class="w-[calc(100vw-2rem)] max-w-sm">
            <flux:menu.heading>กำลังใช้ {{ $currentBadge }}</flux:menu.heading>
            <flux:menu.separator />

            @foreach ($destinations as $dest)
                @if ($dest['ready'])
                    <form method="POST" action="{{ route('tenant.switch', ['tenant' => $tenant->id]) }}" data-ws-switch-form data-target="{{ $dest['id'] }}">
                        @csrf
                        <input type="hidden" name="target" value="{{ $dest['id'] }}">
                        <flux:menu.item as="button" type="submit" icon="{{ $dest['icon'] }}" class="min-h-[44px] h-auto w-full whitespace-normal! items-start text-start" data-testid="ws-switch-item" data-target-id="{{ $dest['id'] }}" aria-label="{{ $dest['switch_label'] }}">
                            <span class="flex min-w-0 flex-1 flex-col items-start gap-0.5 text-start whitespace-normal">
                                <span class="w-full break-words whitespace-normal" data-testid="ws-switch-label">{{ $dest['switch_label'] }}</span>
                                @if ($dest['note'])
                                    <span class="w-full break-words whitespace-normal text-xs text-text-secondary" data-testid="ws-switch-note">{{ $dest['note'] }}</span>
                                @endif
                            </span>
                        </flux:menu.item>
                    </form>
                @else
                    <div class="flex min-h-[44px] w-full items-start gap-2 px-2 py-1.5 text-start text-sm" data-testid="ws-destination-unavailable">
                        <span class="flex min-w-0 flex-1 flex-col items-start gap-0.5">
                            <span class="w-full break-words whitespace-normal text-text-secondary">{{ $dest['switch_label'] }}</span>
                            @if ($dest['unavailable_note'])
                                <span class="w-full break-words whitespace-normal text-xs text-text-secondary" data-testid="ws-switch-unavailable-note">{{ $dest['unavailable_note'] }}</span>
                            @endif
                        </span>
                    </div>
                @endif
            @endforeach

            @if ($addLabel)
                <flux:menu.item as="button" type="button" class="min-h-[44px] h-auto w-full whitespace-normal! text-start" x-on:click="$flux.modal('ws-add').show()" data-testid="ws-add-open-desktop">
                    <flux:icon name="plus" variant="micro" class="me-2 shrink-0" aria-hidden="true" />
                    <span class="min-w-0 break-words whitespace-normal" data-testid="ws-add-label">{{ $addLabel }}</span>
                </flux:menu.item>
            @endif

            <flux:menu.separator />

            <flux:menu.heading><span class="break-all text-text-secondary" data-testid="ws-desktop-email">{{ $email }}</span></flux:menu.heading>
            <flux:menu.item as="button" type="button" icon="moon" x-on:click="$flux.dark = ! $flux.dark" class="min-h-[44px] w-full" data-testid="ws-theme-toggle">
                <span x-text="$flux.dark ? 'โหมดสว่าง' : 'โหมดมืด'">โหมดมืด</span>
            </flux:menu.item>
        </flux:menu>
    </flux:dropdown>
@elseif ($view === 'mobile-actions')
    <div class="flex min-w-0 flex-col gap-2">
        @foreach ($destinations as $dest)
            @if ($dest['ready'])
                <form method="POST" action="{{ route('tenant.switch', ['tenant' => $tenant->id]) }}" data-ws-switch-form data-target="{{ $dest['id'] }}">
                    @csrf
                    <input type="hidden" name="target" value="{{ $dest['id'] }}">
                    <flux:button as="button" type="submit" variant="outline" icon="{{ $dest['icon'] }}" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control! min-h-[44px] h-auto w-full! min-w-0 justify-start dark:bg-surface-overlay! dark:hover:bg-surface-wash! py-2 text-start [&>[data-flux-icon]]:mt-1 whitespace-normal!" data-testid="ws-switch-item" data-target-id="{{ $dest['id'] }}" aria-label="{{ $dest['switch_label'] }}">
                        <span class="flex min-w-0 flex-1 flex-col items-start gap-0.5 text-start whitespace-normal">
                            <span class="w-full break-words whitespace-normal" data-testid="ws-switch-label">{{ $dest['switch_label'] }}</span>
                            @if ($dest['note'])
                                <span class="w-full break-words whitespace-normal text-xs text-text-secondary" data-testid="ws-switch-note">{{ $dest['note'] }}</span>
                            @endif
                        </span>
                    </flux:button>
                </form>
            @else
                <div class="flex min-h-[44px] h-auto w-full min-w-0 items-start gap-2 rounded-lg border border-dashed border-border-subtle px-3 py-2 text-start text-sm" data-testid="ws-destination-unavailable">
                    <span class="flex min-w-0 flex-1 flex-col items-start gap-0.5">
                        <span class="w-full break-words whitespace-normal text-text-secondary">{{ $dest['switch_label'] }}</span>
                        @if ($dest['unavailable_note'])
                            <span class="w-full break-words whitespace-normal text-xs text-text-secondary" data-testid="ws-switch-unavailable-note">{{ $dest['unavailable_note'] }}</span>
                        @endif
                    </span>
                </div>
            @endif
        @endforeach

        @if ($addLabel)
            <flux:button as="button" type="button" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control! min-h-[44px] h-auto w-full! min-w-0 justify-start" x-on:click="$flux.modal('ws-mobile').close(); $flux.modal('ws-add').show()" data-testid="ws-add-open-mobile">
                <flux:icon name="plus" variant="micro" class="me-2 shrink-0" aria-hidden="true" />
                <span class="min-w-0 break-words whitespace-normal text-start" data-testid="ws-add-label">{{ $addLabel }}</span>
            </flux:button>
        @endif
    </div>
@endif
