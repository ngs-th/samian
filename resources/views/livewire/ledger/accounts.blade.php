<div class="min-w-0 space-y-6">
    @if (! $readOnly && $accounts !== [])
        @teleport('#page-actions')
            <div class="min-w-0"><flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" icon="plus" wire:click="openCreate">เพิ่มบัญชี</flux:button></div>
        @endteleport
    @endif
    <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
        <flux:text size="sm">ยอดเงินจริงรวม (ไม่รวมกระเป๋าจัดสรร)</flux:text>
        <x-ds.money :satang="$totalSatang" size="hero" data-testid="money-hero" class="mt-1" />
    </flux:card>
    <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]">
        <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3"><flux:heading level="2">บัญชีทั้งหมด</flux:heading></flux:card.header>
        <flux:card.body class="min-w-0 [--flux-bleed:var(--flux-card-px)]">
        @if ($accounts === [])
            <x-ds.empty :framed="false" title="ยังไม่มีบัญชีเงินจริง" description="เพิ่มบัญชีธนาคาร เงินสด หรือบัตรเครดิตเพื่อเริ่มบันทึก" action="openCreate" button="เพิ่มบัญชีแรก" :read-only="$readOnly" />
        @else
            <flux:table bleed class="w-full whitespace-normal! wrap-anywhere [&_td]:whitespace-normal! [&_th]:whitespace-normal!">
                <flux:table.columns>
                    <flux:table.column>บัญชี</flux:table.column>
                    <flux:table.column class="hidden lg:table-cell">ชนิด</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">ยอดคงเหลือ</flux:table.column>
                    <flux:table.column class="w-[calc(2.75rem+var(--flux-card-px))] lg:w-[calc(2rem+var(--flux-card-px))]"><span class="sr-only">จัดการ</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($accounts as $item)
                        <flux:table.row wire:key="account-row-{{ $item->id }}">
                            <flux:table.cell variant="strong" class="pe-0! lg:pe-3!">
                                <div class="flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1">
                                    <div class="min-w-0 flex-1 basis-24 wrap-anywhere">
                                        {{ $item->name }}
                                        @if ($item->isClosed()) <x-ds.status>ปิดแล้ว</x-ds.status> @endif
                                        <div class="text-sm text-text-secondary lg:hidden">{{ $item->typeLabel() }}</div>
                                    </div>
                                    <span class="ms-auto max-w-full text-end lg:hidden"><x-ds.money :satang="$item->balanceSatang" :mode="$item->isClosed() ? 'closed' : 'balance'" /></span>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="hidden lg:table-cell">{{ $item->typeLabel() }}</flux:table.cell>
                            <flux:table.cell class="hidden lg:table-cell" align="end"><x-ds.money :satang="$item->balanceSatang" :mode="$item->isClosed() ? 'closed' : 'balance'" /></flux:table.cell>
                            <flux:table.cell class="ps-0! align-top">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button variant="ghost" icon="ellipsis-horizontal" square class="size-11! lg:size-8!" aria-label="จัดการ {{ $item->name }}" />
                                    <flux:menu class="min-w-0! w-56 max-w-[90vw] [&_[data-flux-menu-item]]:min-h-11 lg:[&_[data-flux-menu-item]]:min-h-8 [&_[data-flux-menu-item]]:whitespace-normal! [&_[data-flux-menu-item]]:wrap-anywhere">
                                        <flux:menu.item icon="list-bullet" data-testid="account-view-tx-{{ $item->id }}" href="{{ route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id]) }}">ดูรายการ</flux:menu.item>
                                        @if (! $readOnly && ! $item->isClosed())
                                            <flux:menu.item icon="pencil" wire:click="openEdit({{ $item->id }})">เปลี่ยนชื่อ</flux:menu.item>
                                                    <flux:menu.item icon="lock-closed" wire:click="openClose({{ $item->id }})">ปิดบัญชี</flux:menu.item>
                                        @endif
                                    </flux:menu>
                                </flux:dropdown>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
        </flux:card.body>
    </flux:card>

        <x-ds.confirm name="account-create" :tenant="$tenant" method="submitCreate" title="เพิ่มบัญชีเงินจริง">
            <x-ds.field wire:model.live.debounce.300ms="name" label="ชื่อบัญชี" type="text" maxlength="80" placeholder="เช่น กสิกร ออมทรัพย์" />

            <x-ds.field control="radio" wire:model.live="type" variant="pills" label="ชนิด">
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="cash" label="เงินสด" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="bank" label="ธนาคาร" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="credit_card" label="บัตรเครดิต" />
            </x-ds.field>

            <x-ds.field wire:model.live.debounce.300ms="opening_balance" :label="$type === 'credit_card' ? 'ยอดหนี้ตั้งต้น (฿)' : 'ยอดตั้งต้น (฿)'" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" />

            <x-ds.field wire:model.live="opening_date" label="วันที่ยอดตั้งต้น" type="date" />

            @if ($type === 'credit_card')
                <x-ds.field wire:model="credit_limit" label="วงเงินบัตร (฿) — ไม่บังคับ" type="text" inputmode="decimal" description="เว้นว่างถ้าไม่กำหนดวงเงิน" />
            @endif

            <div class="flex flex-col gap-1 rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="create-echo">
                <div>ชื่อบัญชี: <strong>{{ $createEcho['name'] }}</strong></div>
                <div>ยอดที่จะบันทึก: <x-ds.money :satang="$createEcho['stored']" mode="reference" /> · ณ วันที่ {{ $createEcho['opening_date'] }}</div>
                <div>ยอดเงินจริงรวม: <x-ds.money :satang="$createEcho['before']" mode="reference" /> → <x-ds.money :satang="$createEcho['after']" mode="reference" /></div>
            </div>
        </x-ds.confirm>

        <x-ds.confirm name="account-rename" :tenant="$tenant" method="submitRename" title="เปลี่ยนชื่อบัญชี">
            @if ($editing)
                <div class="text-sm text-text-secondary">
                    ชื่อเดิม: {{ $editing->name }} → ชื่อใหม่: {{ $editing_name !== '' ? $editing_name : '—' }}
                </div>
            @endif

            <x-ds.field wire:model.live.debounce.300ms="editing_name" label="ชื่อใหม่" type="text" maxlength="80" />
        </x-ds.confirm>

        <x-ds.confirm name="account-close" :tenant="$tenant" method="submitClose" title="ปิดบัญชี" danger error-key="close">
            @if ($closing)
                <div class="text-sm">
                    <div class="font-medium">{{ $closing->name }}</div>
                    <div class="mt-1 text-text-secondary">
                        ยอดคงเหลือ <x-ds.money :satang="$closing->balanceSatang" mode="reference" /> → ปิดบัญชี (รับรายการใหม่ไม่ได้)
                    </div>
                </div>
            @endif
        </x-ds.confirm>
    </div>
