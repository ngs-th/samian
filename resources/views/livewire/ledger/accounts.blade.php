<div>
    @if (! $readOnly && $accounts !== [])
        <div class="mb-4 flex justify-end">
            <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" icon="plus" wire:click="openCreate">เพิ่มบัญชี</flux:button>
        </div>
    @endif

    @if ($accounts === [])
        <x-ds.empty title="ยังไม่มีบัญชีเงินจริง" description="เพิ่มบัญชีธนาคาร เงินสด หรือบัตรเครดิตเพื่อเริ่มบันทึก" action="openCreate" button="เพิ่มบัญชีแรก" :read-only="$readOnly" />
    @else
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere mb-5 dark:bg-surface-raised!">
            <flux:text size="sm">ยอดเงินจริงรวม (ไม่รวมกระเป๋าจัดสรร)</flux:text>
            <x-ds.money :satang="$totalSatang" size="hero" data-testid="money-hero" class="mt-1" />
        </flux:card>

        {{-- Desktop table (md and up) --}}
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere hidden md:block dark:bg-surface-raised!">
            <flux:table class="w-full" style="table-layout: auto">
                <flux:table.columns>
                    <flux:table.column>บัญชี</flux:table.column>
                    <flux:table.column>ชนิด</flux:table.column>
                    <flux:table.column align="end">ยอดคงเหลือ</flux:table.column>
                    <flux:table.column align="end"><span class="sr-only">จัดการ</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($accounts as $item)
                        <flux:table.row wire:key="account-row-{{ $item->id }}">
                            <flux:table.cell variant="strong" style="width: 100%; max-width: 0">
                                <span class="flex min-w-0 max-w-full items-baseline gap-1">
                                    <span class="min-w-0 truncate {{ $item->isClosed() ? 'font-normal text-text-secondary' : '' }}">{{ $item->name }}</span>
                                    @if ($item->isClosed())
                                        <x-ds.status>ปิดแล้ว</x-ds.status>
                                    @endif
                                </span>
                            </flux:table.cell>
                            <flux:table.cell>{{ $item->typeLabel() }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <x-ds.money :satang="$item->balanceSatang" :mode="$item->isClosed() ? 'closed' : 'balance'" />
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                @if ($readOnly)
                                    <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" size="sm" variant="ghost" icon="list-bullet" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id])" data-testid="account-view-tx-{{ $item->id }}">ดูรายการ</flux:button>
                                @elseif (! $item->isClosed())
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" square aria-label="จัดการ {{ $item->name }}" />
                                        <flux:menu>
                                            <flux:menu.item icon="list-bullet" href="{{ route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id]) }}">ดูรายการ</flux:menu.item>
                                    <flux:menu.item icon="pencil" wire:click="openEdit({{ $item->id }})">เปลี่ยนชื่อ</flux:menu.item>
                                            <flux:menu.item icon="lock-closed" wire:click="openClose({{ $item->id }})">ปิดบัญชี</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>

        {{-- Mobile 2-line list (< md) --}}
        <div class="flex flex-col gap-3 md:hidden">
            @foreach ($accounts as $item)
                <flux:card :highlight="false" wire:key="account-mobile-{{ $item->id }}" class="shadow-none! rounded! min-w-0 wrap-anywhere flex items-start justify-between gap-3 dark:bg-surface-raised!">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline gap-1">
                            <span class="truncate text-sm font-medium {{ $item->isClosed() ? 'text-text-secondary' : '' }}">{{ $item->name }}</span>
                            @if ($item->isClosed())
                                <x-ds.status>ปิดแล้ว</x-ds.status>
                            @endif
                        </div>
                        <div class="mt-0.5 text-xs text-text-secondary">{{ $item->typeLabel() }}</div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <x-ds.money :satang="$item->balanceSatang" :mode="$item->isClosed() ? 'closed' : 'balance'" />
                        @if ($readOnly)
                            <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" size="sm" variant="ghost" icon="list-bullet" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id])" data-testid="account-view-tx-mobile-{{ $item->id }}">ดูรายการ</flux:button>
                        @elseif (! $item->isClosed())
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" square aria-label="จัดการ {{ $item->name }}" />
                                <flux:menu>
                                    <flux:menu.item icon="list-bullet" href="{{ route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id]) }}">ดูรายการ</flux:menu.item>
                                    <flux:menu.item icon="pencil" wire:click="openEdit({{ $item->id }})">เปลี่ยนชื่อ</flux:menu.item>
                                    <flux:menu.item icon="lock-closed" wire:click="openClose({{ $item->id }})">ปิดบัญชี</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        @endif
                    </div>
                </flux:card>
            @endforeach
        </div>
    @endif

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
