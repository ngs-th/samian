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
<body class="min-h-screen bg-[#f9fafb] font-sans text-[15px] leading-[1.65] text-[#1f2937] antialiased dark:bg-[#0f0f0f] dark:text-[#cccccc]">
    <flux:link href="#main-content" variant="ghost" :accent="false" class="sr-only focus:not-sr-only focus:fixed! focus:start-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:bg-[#141414] focus:px-4 focus:py-2 focus:text-[#cccccc]!">
        ข้ามไปเนื้อหาหลัก
    </flux:link>

    <div class="fixed inset-x-0 top-0 z-50 h-[3px]" style="background-color: {{ $tenant->accentColor() }}" aria-hidden="true"></div>

    <flux:sidebar sticky collapsible="mobile" breakpoint="768px" class="z-40! pt-[3px] border-e border-[#e5e2dd] bg-white dark:border-[#262626] dark:bg-[#141414]">
        <flux:sidebar.header class="pt-1">
            <flux:sidebar.brand href="{{ route('tenant.'.($currentPage ?? 'overview'), ['tenant' => $tenant->id]) }}" name="เสมียน" class="font-semibold" />
            <flux:sidebar.collapse class="md:hidden" />
        </flux:sidebar.header>

        <flux:dropdown position="bottom" align="start" class="w-full">
            <flux:sidebar.profile :name="auth()->user()->name ?? ''" :initials="mb_strtoupper(mb_substr(auth()->user()->name ?? 'ผ', 0, 1))" :chevron="true" />
            <flux:menu>
                <flux:menu.heading>คุณอยู่ในบัญชี {{ $tenant->badgeLabel() }}</flux:menu.heading>
                <flux:menu.separator />
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                        ออกจากระบบเพื่อเข้าอีกบัญชี
                    </flux:menu.item>
                </form>
            </flux:menu>
        </flux:dropdown>

        <div class="px-3 pb-1">
            <flux:badge variant="outline" size="sm" icon="{{ $tenant->icon() }}" class="max-w-full border-[#e5e2dd] dark:border-[#333333]">
                <span class="inline-flex min-w-0 items-center gap-1.5" data-testid="tenant-badge" data-tenant-id="{{ $tenant->id }}">
                    <span class="inline-block size-2 shrink-0 rounded-full" style="background-color: {{ $tenant->accentColor() }}" aria-hidden="true"></span>
                    <span class="truncate" data-testid="tenant-badge-label">{{ $tenant->badgeLabel() }}</span>
                </span>
            </flux:badge>
        </div>

        <flux:sidebar.nav aria-label="เมนูหลัก">
            @foreach (\App\Livewire\Shell\Navigation::GROUPS as $group)
                <flux:sidebar.group :heading="$group['heading']">
                    @foreach ($group['items'] as $itemKey)
                        @php $item = \App\Livewire\Shell\Navigation::page($itemKey); @endphp
                        <flux:sidebar.item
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

        <flux:sidebar.nav aria-label="บัญชีและธีม">
            <flux:sidebar.item icon="moon" x-data="" x-on:click="$flux.dark = ! $flux.dark" class="cursor-pointer" role="button" x-bind:aria-pressed="$flux.dark ? 'true' : 'false'">
                <span x-text="$flux.dark ? 'โหมดสว่าง' : 'โหมดมืด'">โหมดมืด</span>
            </flux:sidebar.item>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:sidebar.item icon="arrow-right-start-on-rectangle" as="button" type="submit" class="w-full text-start">
                    ออกจากระบบ
                </flux:sidebar.item>
            </form>
        </flux:sidebar.nav>
    </flux:sidebar>

    <flux:header class="sticky top-[3px] z-20 gap-2 border-b border-[#e5e2dd] bg-white px-4 md:hidden dark:border-[#262626] dark:bg-[#141414]">
        <flux:sidebar.toggle icon="bars-3" class="md:hidden" />
        <flux:brand href="{{ route('tenant.'.($currentPage ?? 'overview'), ['tenant' => $tenant->id]) }}" name="เสมียน" class="me-0 font-semibold" />
        <flux:spacer />
        <flux:badge variant="outline" size="sm" icon="{{ $tenant->icon() }}" class="border-[#e5e2dd] dark:border-[#333333]">
            <span class="inline-flex items-center gap-1.5" data-testid="tenant-badge-mobile">
                <span class="inline-block size-2 rounded-full" style="background-color: {{ $tenant->accentColor() }}" aria-hidden="true"></span>
                <span>{{ $tenant->typeLabel() }}</span>
            </span>
        </flux:badge>
    </flux:header>

    <flux:main id="main-content" class="max-w-full pb-24 md:max-w-[1200px] md:pb-10">
        @if ($tenant->isSuspended())
            <flux:callout variant="warning" icon="exclamation-triangle" heading="บัญชีนี้ถูกพักการใช้งานชั่วคราว" class="mb-6 [--callout-heading:var(--color-amber-900)]! [--callout-text:var(--color-amber-900)]! dark:[--callout-heading:var(--color-amber-200)]! dark:[--callout-text:var(--color-amber-200)]!" data-testid="suspended-banner">
                <flux:text>บัญชี {{ $tenant->badgeLabel() }} อยู่ระหว่างพักการใช้งาน แก้ไขรายการไม่ได้ แต่ส่งออกข้อมูลได้ตามปกติ</flux:text>
                <div class="mt-2">
                    <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="route('tenant.settings', ['tenant' => $tenant->id])" data-testid="banner-export-link">ส่งออกข้อมูล</flux:button>
                </div>
            </flux:callout>
        @elseif ($tenant->readOnly())
            <flux:callout variant="warning" icon="exclamation-triangle" heading="โหมดอ่านอย่างเดียว" class="mb-6 [--callout-heading:var(--color-amber-900)]! [--callout-text:var(--color-amber-900)]! dark:[--callout-heading:var(--color-amber-200)]! dark:[--callout-text:var(--color-amber-200)]!" data-testid="readonly-banner">
                <flux:text>บัญชีนี้อยู่ในโหมดอ่านอย่างเดียวชั่วคราว ส่งออกข้อมูลได้ตามปกติ</flux:text>
                <div class="mt-2">
                    <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="route('tenant.settings', ['tenant' => $tenant->id])" data-testid="banner-export-link">ส่งออกข้อมูล</flux:button>
                </div>
            </flux:callout>
        @endif

        {{ $slot }}
    </flux:main>

    @php $bottomTabClass = 'flex-col justify-center gap-0.5 h-14! px-1! py-1.5 text-xs [&>[data-content]]:ms-0! [&>[data-content]]:flex-none! [&>[data-content]]:text-xs! [&>[data-content]]:leading-normal!'; @endphp
    <nav class="fixed inset-x-0 bottom-0 z-30 grid {{ $tenant->readOnly() ? 'grid-cols-3' : 'grid-cols-4' }} border-t border-[#e5e2dd] bg-white md:hidden dark:border-[#262626] dark:bg-[#141414]" aria-label="เมนูด้านล่าง">
        <flux:navbar.item icon="home" :href="route('tenant.overview', ['tenant' => $tenant->id])" :current="($currentPage ?? 'overview') === 'overview'" :aria-current="($currentPage ?? 'overview') === 'overview' ? 'page' : null" :class="$bottomTabClass">
            ภาพรวม
        </flux:navbar.item>
        <flux:navbar.item icon="list-bullet" :href="route('tenant.transactions', ['tenant' => $tenant->id])" :current="($currentPage ?? 'overview') === 'transactions'" :aria-current="($currentPage ?? 'overview') === 'transactions' ? 'page' : null" :class="$bottomTabClass">
            รายการ
        </flux:navbar.item>
        <flux:navbar.item icon="inbox" :href="route('tenant.inbox', ['tenant' => $tenant->id])" :current="($currentPage ?? 'overview') === 'inbox'" :aria-current="($currentPage ?? 'overview') === 'inbox' ? 'page' : null" :class="$bottomTabClass">
            กล่องตรวจ
        </flux:navbar.item>
        @if (! $tenant->readOnly())
            <flux:navbar.item icon="plus" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'open' => 1])" data-testid="bottom-record-btn" :class="$bottomTabClass">
                บันทึก
            </flux:navbar.item>
        @endif
    </nav>

    <flux:toast />
    @fluxScripts
</body>
</html>
