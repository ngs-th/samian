<div>
    @if (! $readOnly)
        <div class="mb-4 flex justify-end">
            <flux:button variant="primary" icon="plus" wire:click="openCreate">{{ $accounts === [] ? 'เพิ่มบัญชีแรก' : 'เพิ่มบัญชี' }}</flux:button>
        </div>
    @endif

    @if ($accounts === [])
        <flux:card>
            <flux:text>ยังไม่มีบัญชีเงินจริง</flux:text>
        </flux:card>
    @else
        <flux:card class="mb-5">
            <flux:text size="sm">ยอดเงินจริงรวม (ไม่รวมกระเป๋าจัดสรร)</flux:text>
            <div data-testid="money-hero" class="money-hero mt-1 text-3xl font-semibold tracking-tight sm:text-4xl" aria-label="ยอดเงินจริงรวม {{ \App\Domain\Ledger\Satang::hero($totalSatang) }}">{{ \App\Domain\Ledger\Satang::hero($totalSatang) }}</div>
        </flux:card>

        {{-- Desktop table (md and up) --}}
        <flux:card class="hidden md:block">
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
                                    <span class="min-w-0 truncate {{ $item->isClosed() ? 'font-normal text-[#6b7280] dark:text-[#888888]' : '' }}">{{ $item->name }}</span>
                                    @if ($item->isClosed())
                                        <span class="shrink-0 whitespace-nowrap font-normal text-[#6b7280] dark:text-[#888888]">(ปิดแล้ว)</span>
                                    @endif
                                </span>
                            </flux:table.cell>
                            <flux:table.cell>{{ $item->typeLabel() }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <span class="money {{ $item->isClosed() ? 'text-[#6b7280] dark:text-[#888888]' : '' }}">{{ \App\Domain\Ledger\Satang::hero($item->balanceSatang) }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                @if ($readOnly)
                                    <flux:button size="sm" variant="ghost" icon="list-bullet" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id])" data-testid="account-view-tx-{{ $item->id }}">ดูรายการ</flux:button>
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
                <flux:card wire:key="account-mobile-{{ $item->id }}" class="flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline gap-1">
                            <span class="truncate text-sm font-medium {{ $item->isClosed() ? 'text-[#6b7280] dark:text-[#888888]' : '' }}">{{ $item->name }}</span>
                            @if ($item->isClosed())
                                <span class="shrink-0 whitespace-nowrap text-xs font-normal text-[#6b7280] dark:text-[#888888]">(ปิดแล้ว)</span>
                            @endif
                        </div>
                        <div class="mt-0.5 text-xs text-[#6b7280] dark:text-[#888888]">{{ $item->typeLabel() }}</div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <span class="money text-sm {{ $item->isClosed() ? 'text-[#6b7280] dark:text-[#888888]' : '' }}">{{ \App\Domain\Ledger\Satang::hero($item->balanceSatang) }}</span>
                        @if ($readOnly)
                            <flux:button size="sm" variant="ghost" icon="list-bullet" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'account_id' => $item->id])" data-testid="account-view-tx-mobile-{{ $item->id }}">ดูรายการ</flux:button>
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

    <flux:modal name="account-create" class="w-full max-w-lg border-t-4 border-t-[#7a6420] dark:border-t-[#aa9a6a]">
        <form wire:submit="submitCreate" class="flex flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">เพิ่มบัญชีเงินจริง</flux:heading>
            </div>
            <div class="rounded-lg bg-black/3 px-3 py-2 text-sm dark:bg-white/8">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>

            <flux:input wire:model.live.debounce.300ms="name" label="ชื่อบัญชี" type="text" maxlength="80" placeholder="เช่น กสิกร ออมทรัพย์" />

            <flux:radio.group wire:model.live="type" variant="segmented" label="ชนิด" data-wrap-group>
                <flux:radio value="cash" label="เงินสด" />
                <flux:radio value="bank" label="ธนาคาร" />
                <flux:radio value="credit_card" label="บัตรเครดิต" />
            </flux:radio.group>

            <flux:input wire:model.live.debounce.300ms="opening_balance" label="{{ $type === 'credit_card' ? 'ยอดหนี้ตั้งต้น (฿)' : 'ยอดตั้งต้น (฿)' }}" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" />

            <flux:input wire:model.live="opening_date" label="วันที่ยอดตั้งต้น" type="date" />

            @if ($type === 'credit_card')
                <flux:input wire:model="credit_limit" label="วงเงินบัตร (฿) — ไม่บังคับ" type="text" inputmode="decimal" placeholder="เว้นว่างถ้าไม่กำหนด" />
            @endif

            <div class="flex flex-col gap-1 rounded-lg bg-black/3 px-3 py-2 text-sm dark:bg-white/8" data-testid="create-echo">
                <div>ชื่อบัญชี: <strong>{{ $createEcho['name'] }}</strong></div>
                <div>ยอดที่จะบันทึก: <span class="money">{{ $createEcho['stored'] }}</span> · ณ วันที่ <span class="money">{{ $createEcho['opening_date'] }}</span></div>
                <div>ยอดเงินจริงรวม: <span class="money">{{ $createEcho['before'] }}</span> → <span class="money">{{ $createEcho['after'] }}</span></div>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="account-rename" class="w-full max-w-lg border-t-4 border-t-[#7a6420] dark:border-t-[#aa9a6a]">
        <form wire:submit="submitRename" class="flex flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">เปลี่ยนชื่อบัญชี</flux:heading>
            </div>
            <div class="rounded-lg bg-black/3 px-3 py-2 text-sm dark:bg-white/8">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>

            @if ($editing)
                <div class="text-sm text-[#5c5c5c] dark:text-[#888888]">
                    ชื่อเดิม: {{ $editing->name }} → ชื่อใหม่: {{ $editing_name !== '' ? $editing_name : '—' }}
                </div>
            @endif

            <flux:input wire:model.live.debounce.300ms="editing_name" label="ชื่อใหม่" type="text" maxlength="80" />

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="account-close" class="w-full max-w-lg border-t-4 border-t-[#7a6420] dark:border-t-[#aa9a6a]">
        <form wire:submit="submitClose" class="flex flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">ปิดบัญชี</flux:heading>
            </div>
            <div class="rounded-lg bg-black/3 px-3 py-2 text-sm dark:bg-white/8">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>

            @if ($closing)
                <div class="text-sm">
                    <div class="font-medium">{{ $closing->name }}</div>
                    <div class="mt-1 text-[#5c5c5c] dark:text-[#888888]">
                        ยอดคงเหลือ <span class="money">{{ \App\Domain\Ledger\Satang::hero($closing->balanceSatang) }}</span> → ปิดบัญชี (รับรายการใหม่ไม่ได้)
                    </div>
                </div>
            @endif

            <flux:error name="close" />

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
