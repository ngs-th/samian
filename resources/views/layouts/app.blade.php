<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data x-bind:class="$flux.dark ? 'dark' : ''">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'เสมียน' }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
</head>
<body
    class="min-h-screen bg-surface-base font-sans text-body leading-[1.65] text-text-primary antialiased"
    data-workspace-current="{{ $tenant->badgeLabel() }}"
    data-workspace-current-id="{{ $tenant->id }}"
    data-workspace-current-name="{{ $tenant->name }}"
    data-workspace-current-type="{{ $tenant->typeLabel() }}"
    data-workspace-active="1"
    data-money-owner="{{ auth()->id() }}"
    data-money-tenants="{{ collect(app(\App\Domain\Tenant\Contracts\TenantRegistry::class)->forOwner((int) auth()->id()))->pluck('id')->implode(',') }}"
    data-money-writable="{{ $tenant->readOnly() ? '0' : '1' }}"
    data-money-recent="{{ route('tenant.recent-writes', ['tenant' => $tenant->id]) }}"
    data-workspace-target="{{ $workspaceRetryTarget ?? '' }}"
    data-workspace-retry-label="{{ $workspaceRetryLabel ?? '' }}"
    data-workspace-switch-error="{{ $workspaceSwitchError ?? '' }}"
    data-workspace-switched="{{ $workspaceToast ?? '' }}"
    data-workspace-stale-on-load="{{ ! empty($workspaceStaleOnLoad) ? '1' : '0' }}"
    data-workspace-stale-write="{{ ! empty($workspaceStaleWrite) ? '1' : '0' }}"
    data-workspace-stale-old-label="{{ filled($workspaceStaleOldLabel ?? null) ? $workspaceStaleOldLabel : $tenant->badgeLabel() }}"
>
    <flux:link href="#main-content" variant="ghost" :accent="false" class="sr-only focus:not-sr-only focus:fixed! focus:start-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:bg-action focus:px-4 focus:py-2 focus:text-on-action!">
        ข้ามไปเนื้อหาหลัก
    </flux:link>

    <div class="pointer-events-none fixed inset-x-0 top-0 z-30 h-[3px]" style="background-color: {{ $tenant->accentColor() }}" aria-hidden="true"></div>

    <flux:sidebar sticky collapsible="mobile" breakpoint="64rem" class="max-w-[85vw] pt-[3px] border-e border-border-subtle bg-surface-raised">
        <flux:sidebar.header class="pt-1 min-w-0 justify-between">
            <flux:sidebar.brand href="{{ route('tenant.'.($currentPage ?? 'overview'), ['tenant' => $tenant->id]) }}" name="เสมียน" class="font-semibold min-w-0 h-auto! min-h-11" />
            <flux:sidebar.collapse tooltip="ปิดเมนู" class="size-11! lg:hidden [&_button]:size-11!" />
        </flux:sidebar.header>

        <div class="min-w-0 pb-2">
            <flux:button data-drawer-switch variant="outline" class="lg:hidden! min-h-11 h-auto! w-full min-w-0 px-2! border-border-control!" aria-label="สลับบัญชี {{ $tenant->badgeLabel() }}">
                <span class="shrink-0">{{ $tenant->typeLabel() }}</span>
                <span class="min-w-0 truncate">{{ $tenant->name }}</span>
                <flux:icon.chevron-down class="size-4 shrink-0" />
            </flux:button>
            <livewire:shell.workspace-switcher view="desktop" :key="'ws-desktop-'.$tenant->id" />
        </div>

        <flux:sidebar.nav aria-label="เมนูหลัก">
            @foreach (\App\Livewire\Shell\Navigation::GROUPS as $group)
                <flux:sidebar.group :heading="$group['heading']">
                    @foreach ($group['items'] as $itemKey)
                        @php $item = \App\Livewire\Shell\Navigation::page($itemKey); @endphp
                        <flux:sidebar.item
                            :accent="false" class="h-auto! min-h-11 whitespace-normal! wrap-anywhere lg:min-h-8"
                            :icon="$item['icon']"
                            :href="route('tenant.'.$itemKey, ['tenant' => $tenant->id])"
                            :current="($currentPage ?? 'overview') === $itemKey"
                            :aria-current="($currentPage ?? 'overview') === $itemKey ? 'page' : null"
                        >
                            {{ $item['label'] }}
                        </flux:sidebar.item>
                    @endforeach
                </flux:sidebar.group>
            @endforeach
        </flux:sidebar.nav>

        <flux:sidebar.spacer />

        <flux:sidebar.nav aria-label="ตั้งค่า">
            <flux:sidebar.item icon="cog-6-tooth" :accent="false" :href="route('tenant.settings', ['tenant' => $tenant->id])" :current="($currentPage ?? '') === 'settings'" class="h-auto! min-h-11 lg:min-h-8">ตั้งค่า</flux:sidebar.item>
        </flux:sidebar.nav>
        <flux:separator variant="subtle" />
        <flux:dropdown position="top" align="start" class="min-w-0">
            <flux:sidebar.profile :name="auth()->user()->email" icon-trailing="chevron-up-down" class="h-auto! min-h-11 min-w-0 w-full lg:min-h-9" aria-label="เมนูผู้ใช้ {{ auth()->user()->email }}" />
            <flux:menu class="max-w-[85vw]">
                <flux:menu.heading><span class="break-all text-text-primary" data-testid="sidebar-email">{{ auth()->user()->email }}</span></flux:menu.heading>
                <flux:menu.item as="button" type="button" icon="moon" x-on:click="$flux.dark = ! $flux.dark" class="min-h-11 lg:min-h-8" data-testid="ws-theme-toggle">
                    <span x-text="$flux.dark ? 'โหมดสว่าง' : 'โหมดมืด'">โหมดมืด</span>
                </flux:menu.item>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full min-h-11 lg:min-h-8">ออกจากระบบ</flux:menu.item>
                </form>
            </flux:menu>
        </flux:dropdown>
    </flux:sidebar>

    <flux:header data-behind-drawer sticky class="min-w-0 gap-2 px-2! @container border-b border-border-subtle bg-surface-raised lg:hidden!">
        <flux:sidebar.toggle icon="bars-3" aria-label="เปิดเมนู" class="size-11! shrink-0" />
        <flux:brand href="{{ route('tenant.'.($currentPage ?? 'overview'), ['tenant' => $tenant->id]) }}" name="เสมียน" class="me-0 shrink-0 hidden! @wordmark:flex! font-semibold" />
        <flux:spacer class="min-w-0" />
        <flux:button
            variant="outline"
            class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 h-auto! min-h-11 px-2! w-auto min-w-0 shrink border-border-control! bg-surface-raised text-sm"
            aria-label="บัญชีที่ใช้อยู่ {{ $tenant->badgeLabel() }} เปิดเมนูสลับบัญชี"
            x-data
            x-on:click="$flux.modal('ws-mobile').show()"
            data-account-badge data-testid="ws-mobile-trigger"
        >
            <span class="flex w-full min-w-0 items-center gap-1" data-testid="ws-mobile-inner">
                <span class="inline-block size-2 shrink-0 rounded-full" style="background-color: {{ $tenant->accentColor() }}" aria-hidden="true"></span>
                <span class="shrink-0 font-medium whitespace-nowrap" data-testid="ws-mobile-type">{{ $tenant->typeLabel() }} ·</span>
                <span class="min-w-0 truncate" data-testid="ws-mobile-name">{{ $tenant->name }}</span>
                <flux:icon name="chevron-down" variant="micro" class="size-3 shrink-0" />
            </span>
        </flux:button>
    </flux:header>

    <flux:main container data-behind-drawer id="main-content" class="space-y-6 min-w-0 max-w-[1200px]! px-4! pt-6! pb-[calc(8rem+env(safe-area-inset-bottom))]! lg:px-8! lg:pt-8! lg:pb-8!">
        @if ($workspaceSwitchError !== null)
            <div data-testid="workspace-switch-error">
                <flux:callout variant="danger" data-danger icon="exclamation-triangle" class="mb-6" heading="{{ $workspaceSwitchError }}">
                    <div class="mt-2">
                        <flux:button size="sm" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="arrow-path" x-data x-on:click="$dispatch('workspace-retry')" data-testid="workspace-switch-retry">ลองอีกครั้ง</flux:button>
                    </div>
                </flux:callout>
            </div>
        @endif

        @if ($tenant->isSuspended())
            <flux:callout data-info variant="warning" icon="exclamation-triangle" heading="บัญชีนี้ถูกพักการใช้งานชั่วคราว" class="mb-6" data-testid="suspended-banner">
                <flux:text>บัญชี {{ $tenant->badgeLabel() }} อยู่ระหว่างพักการใช้งาน แก้ไขรายการไม่ได้ แต่ส่งออกข้อมูลได้ตามปกติ</flux:text>
                <div class="mt-2">
                    <flux:button size="sm" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="arrow-down-tray" :href="route('tenant.settings', ['tenant' => $tenant->id])" data-testid="banner-export-link">ส่งออกข้อมูล</flux:button>
                </div>
            </flux:callout>
        @elseif ($tenant->readOnly())
            <flux:callout data-info variant="warning" icon="exclamation-triangle" heading="โหมดอ่านอย่างเดียว" class="mb-6" data-testid="readonly-banner">
                <flux:text>บัญชีนี้อยู่ในโหมดอ่านอย่างเดียวชั่วคราว ส่งออกข้อมูลได้ตามปกติ</flux:text>
                <div class="mt-2">
                    <flux:button size="sm" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="arrow-down-tray" :href="route('tenant.settings', ['tenant' => $tenant->id])" data-testid="banner-export-link">ส่งออกข้อมูล</flux:button>
                </div>
            </flux:callout>
        @endif

        <x-write-outcome />
        {{ $slot }}
    </flux:main>

    @php $bottomTabClass = 'flex-col justify-center gap-1 h-auto! min-h-14 text-center data-current:after:hidden data-current:[&>[data-content]]:underline data-current:[&>[data-content]]:font-bold min-w-0 px-1! py-1.5 text-xs [&>[data-content]]:ms-0! [&>[data-content]]:flex-none! [&>[data-content]]:text-xs! [&>[data-content]]:leading-normal! [&>[data-content]]:whitespace-normal! [&>[data-content]]:max-w-full! [&>[data-content]]:wrap-anywhere! [&>[data-content]]:leading-tight!'; @endphp
    {{-- z-10 must stay below Flux sidebar drawer and backdrop (z-20) so the mobile drawer is not covered --}}
    <flux:navbar data-behind-drawer class="fixed inset-x-0 bottom-0 z-10 grid! {{ $tenant->readOnly() ? 'grid-cols-3' : 'grid-cols-4' }} items-stretch gap-0! border-t border-border-subtle bg-surface-raised! py-0! pb-[env(safe-area-inset-bottom)]! lg:hidden!" aria-label="เมนูด้านล่าง">
        <flux:navbar.item icon="home" :href="route('tenant.overview', ['tenant' => $tenant->id])" :current="($currentPage ?? 'overview') === 'overview'" :aria-current="($currentPage ?? 'overview') === 'overview' ? 'page' : null" :class="$bottomTabClass">
            ภาพรวม
        </flux:navbar.item>
        <flux:navbar.item icon="list-bullet" :href="route('tenant.transactions', ['tenant' => $tenant->id])" :current="($currentPage ?? 'overview') === 'transactions'" :aria-current="($currentPage ?? 'overview') === 'transactions' ? 'page' : null" :class="$bottomTabClass">
            รายการ
        </flux:navbar.item>
        <flux:navbar.item icon="inbox" :href="route('tenant.inbox', ['tenant' => $tenant->id])" :current="($currentPage ?? 'overview') === 'inbox'" :aria-current="($currentPage ?? 'overview') === 'inbox' ? 'page' : null" :class="$bottomTabClass">
            ร่างรอตรวจ
        </flux:navbar.item>
        @if (! $tenant->readOnly())
            <flux:navbar.item icon="plus" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'open' => 1])" data-testid="bottom-record-btn" :class="$bottomTabClass">
                บันทึก
            </flux:navbar.item>
        @endif
    </flux:navbar>

    <flux:modal name="ws-mobile" variant="flyout" position="bottom" :closable="false" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! max-h-[85dvh]! max-w-full! w-full" data-testid="ws-mobile-sheet">
        <div class="flex flex-col gap-4 pb-2">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading size="lg" level="2" id="ws-mobile-sheet-heading" autofocus tabindex="-1" data-testid="ws-mobile-sheet-title">สลับบัญชี</flux:heading>
                    <flux:text size="sm" class="mt-1 wrap-anywhere">กำลังใช้ {{ $tenant->badgeLabel() }}</flux:text>
                </div>
                <flux:modal.close>
                    <flux:button variant="ghost" icon="x-mark" aria-label="ปิด" class="size-11 min-h-11 min-w-11 shrink-0" data-testid="ws-mobile-sheet-close" />
                </flux:modal.close>
            </div>

            <livewire:shell.workspace-switcher view="mobile-actions" :key="'ws-mobile-actions-'.$tenant->id" />
        </div>
    </flux:modal>

    <livewire:shell.workspace-panel
        :missing-type="$workspaceMissingType ?? ''"
        :source-badge="$tenant->badgeLabel()"
        :key="'ws-add-'.$tenant->id"
    />

    <x-recent-writes>{{ $tenant->badgeLabel() }}</x-recent-writes>
    <flux:modal name="ws-unsaved" :closable="false" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full max-w-[min(32rem,calc(100vw-32px))]! rounded!" data-testid="ws-unsaved-modal">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg" level="2" id="ws-unsaved-title" autofocus tabindex="-1" data-testid="ws-unsaved-title">มีข้อมูลที่ยังไม่บันทึก</flux:heading>
            <flux:text data-testid="ws-unsaved-body">ข้อมูลที่กรอกใน {{ $tenant->badgeLabel() }} จะหายไปเมื่อสลับไป <span data-testid="ws-unsaved-target"></span></flux:text>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" type="button" variant="primary" data-testid="ws-unsaved-stay">อยู่ต่อ</flux:button>
                </flux:modal.close>
                <flux:button type="button" variant="danger" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 bg-danger! text-on-danger! hover:bg-danger/90! dark:border! dark:border-border-control!" data-testid="ws-unsaved-discard" x-on:click="window.samianDiscardAndSwitch && window.samianDiscardAndSwitch()">ทิ้งแล้วสลับ</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="ws-stale" :closable="false" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full max-w-[min(32rem,calc(100vw-32px))]! rounded! border-t-4 border-t-negative!" data-testid="ws-stale-modal">
        <div class="flex flex-col gap-4">
            <flux:heading size="lg" level="2" id="ws-stale-title" autofocus tabindex="-1" data-testid="ws-stale-title">แท็บนี้ใช้บันทึกต่อไม่ได้</flux:heading>
            <flux:text data-testid="ws-stale-body">
                แท็บนี้เปิดบัญชี <span data-testid="ws-stale-old-label">{{ filled($workspaceStaleOldLabel ?? null) ? $workspaceStaleOldLabel : $tenant->badgeLabel() }}</span> ค้างไว้ แต่มีการสลับบัญชีหรือออกจากระบบแล้วเข้าสู่ระบบใหม่<span data-testid="ws-stale-unsaved-sentence" hidden> รายการนี้ยังไม่ถูกบันทึก</span>
            </flux:text>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" type="button" variant="ghost" data-testid="ws-stale-close">ปิดเพื่อคัดลอกข้อมูล</flux:button>
                </flux:modal.close>
                <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" :href="route('home')" data-testid="ws-stale-goto-active">ไปบัญชีที่ใช้อยู่</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:toast />
    @fluxScripts
</body>
</html>
