<div class="flex min-w-0 flex-col gap-5 wrap-anywhere [&_ui-radio]:scroll-mt-32 [&_button]:scroll-mt-32 [&_input]:scroll-mt-32 [&_[data-flux-button]]:min-h-11 [&_button]:min-w-11 [&_input]:min-h-11 [&_select]:min-h-11 [&_[data-flux-button]]:h-auto! [&_[data-flux-button]]:max-w-full [&_[data-flux-button]]:whitespace-normal! [&_[data-flux-button]]:py-2" data-testid="pending-surface" x-data
    x-on:pending-invalid="$nextTick(() => $el.querySelector('dialog[open] [name=' + $event.detail.field + ']')?.focus())"
    x-on:pending-saved="$nextTick(() => $el.querySelector('[data-testid=pending-detail-status]')?.focus())">
    @if ($saved_message && ! $detail)
        <div class="rounded-lg border border-positive bg-surface-raised px-3 py-2 text-sm" data-testid="pending-saved-banner" role="status">
            {{ $saved_message }}
            <flux:button size="sm" variant="ghost" wire:click="$set('saved_message', null)">ปิด</flux:button>
        </div>
    @endif

    <div class="flex flex-col gap-3">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <flux:text size="sm" class="text-text-secondary">รายการรอรับและรอจ่ายของบัญชี {{ $tenant->badgeLabel() }}</flux:text>
            </div>
            @if ($writable && ($rows || $filtersActive))
                <flux:button variant="primary" icon="plus" wire:click="openCreate" class="shrink-0 self-start" data-testid="pending-create-btn">เพิ่มรายการค้าง</flux:button>
            @endif
        </div>

        <flux:radio.group wire:model.live="direction" variant="pills" label="ประเภทรายการ" data-testid="pending-direction-tabs" data-wrap-group>
            <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="receivable" label="รอรับ ({{ $receivableOpen }})" data-testid="pending-tab-receivable" />
            <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="payable" label="รอจ่าย ({{ $payableOpen }})" data-testid="pending-tab-payable" />
        </flux:radio.group>

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <flux:radio.group wire:model.live="filter" variant="pills" label="ตัวกรอง" data-testid="pending-filter-tabs" data-wrap-group>
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="all" label="ทั้งหมด" data-testid="pending-filter-all" />
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="overdue" label="เกินกำหนด" data-testid="pending-filter-overdue" />
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="next7" label="7 วันนี้" data-testid="pending-filter-next7" />
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="part" label="ชำระบางส่วน" data-testid="pending-filter-part" />
            </flux:radio.group>
            <div class="w-full lg:max-w-xs">
                <flux:input wire:model.live.debounce.300ms="counterparty_search" icon="magnifying-glass" placeholder="ค้นหาคู่ค้า อ้างอิง" aria-label="ค้นหารายการค้าง" data-testid="pending-search" />
            </div>
        </div>

        @if ($filtersActive)
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-text-secondary">
                <span data-testid="pending-result-count">แสดง {{ count($rows) }} รายการ</span>
                <flux:button size="sm" variant="ghost" wire:click="clearFilters" data-testid="pending-clear-filters">ล้างตัวกรอง</flux:button>
            </div>
        @endif
    </div>

    <div wire:loading.delay wire:target="direction,filter,counterparty_search">
        <flux:skeleton.group animate="pulse"><flux:skeleton.line /><flux:skeleton.line /></flux:skeleton.group>
    </div>
    @if ($readError !== null)
        <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="โหลดรายการไม่สำเร็จ" data-testid="pending-error">
            <flux:text>{{ $readError }}</flux:text>
            <flux:button variant="ghost" size="sm" wire:click="$refresh" class="mt-2" data-testid="pending-retry">ลองอีกครั้ง</flux:button>
        </flux:callout>
    @elseif ($rows === [])
        <flux:card class="dark:bg-surface-raised!" data-testid="pending-empty">
            <div class="flex flex-col gap-1">
                <flux:text>{{ $filtersActive ? 'ไม่มีรายการตามเงื่อนไขนี้' : ($direction === 'receivable' ? 'ยังไม่มีรายการรอรับ' : 'ยังไม่มีรายการรอจ่าย') }}</flux:text>
                @if ($filtersActive)
                    <div class="mt-3"><flux:button variant="outline" size="sm" wire:click="clearFilters" data-testid="pending-empty-clear">ล้างตัวกรอง</flux:button></div>
                @elseif ($writable)
                    <div class="mt-3"><flux:button variant="primary" icon="plus" wire:click="openCreate" data-testid="pending-empty-create">เพิ่มรายการ</flux:button></div>
                @endif
            </div>
        </flux:card>
    @else
        <flux:table class="w-full whitespace-normal! wrap-anywhere [&_td]:px-1! [&_th]:px-1!" data-testid="pending-list">
            <flux:table.columns>
                <flux:table.column class="lg:w-1/4">คู่ค้า / อ้างอิง</flux:table.column>
                <flux:table.column class="hidden lg:table-cell">ครบกำหนด</flux:table.column>
                <flux:table.column align="end" class="hidden lg:table-cell">ยอดเต็ม</flux:table.column>
                <flux:table.column align="end" class="hidden lg:table-cell">คงค้าง</flux:table.column>
                <flux:table.column class="hidden lg:table-cell">สถานะ</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($rows as $item)
                    @php
                        $status = $item->isOverdue($today) ? 'เกินกำหนด'.($item->isPartiallySettled() ? ' · ชำระบางส่วน' : '') : $item->statusLabel();
                    @endphp
                    <flux:table.row wire:key="pi-row-{{ $item->id }}" data-testid="pending-row-{{ $item->id }}">
                        <flux:table.cell variant="strong">
                            <div class="flex min-w-0 flex-wrap items-baseline gap-x-3">
                                <flux:button variant="ghost" wire:click="openDetail({{ $item->id }})" class="min-w-11 justify-start! px-0! text-start underline wrap-anywhere" data-testid="pending-name-{{ $item->id }}">{{ $item->counterpartyName }}</flux:button>
                                <span class="ms-auto min-w-0 text-end lg:hidden" data-testid="pending-remaining-mobile-{{ $item->id }}">
                                    <span class="sr-only">คงค้าง</span>
                                    <x-pending-amount :satang="$item->status === 'cancelled' ? null : $item->remainingSatang()" />
                                </span>
                            </div>
                            @if ($item->referenceCode !== '')<div class="text-sm">{{ $item->referenceCode }}</div>@endif
                            <div class="lg:hidden text-sm text-text-secondary">ครบกำหนด {{ $satang::thaiDate($item->dueDate) }} · {{ $status }}</div>
                        </flux:table.cell>
                        <flux:table.cell class="hidden lg:table-cell">{{ $satang::thaiDate($item->dueDate) }}</flux:table.cell>
                        <flux:table.cell align="end" class="hidden lg:table-cell"><x-pending-amount :satang="$item->amountSatang" /></flux:table.cell>
                        <flux:table.cell align="end" class="hidden lg:table-cell align-top" data-testid="pending-remaining-{{ $item->id }}">
                            <x-pending-amount :satang="$item->status === 'cancelled' ? null : $item->remainingSatang()" />
                        </flux:table.cell>
                        <flux:table.cell class="hidden lg:table-cell" data-testid="pending-status-{{ $item->id }}">{{ $status }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    <flux:modal name="pending-detail" variant="flyout" position="right" class="w-full max-w-full! lg:max-w-md! p-4! dark:bg-surface-raised!" data-testid="pending-detail">
        @if ($readError)
            <flux:text>{{ $readError }}</flux:text>
            <flux:button wire:click="$refresh">ลองอีกครั้ง</flux:button>
        @elseif ($detail)
            <div class="flex flex-col gap-4">
                <div class="pe-12">
                    <flux:subheading size="sm">{{ $detail->directionLabel() }} · ครบกำหนด {{ $satang::thaiDate($detail->dueDate) }}</flux:subheading>
                    <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1 wrap-anywhere">{{ $detail->counterpartyName }}</flux:heading>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-text-secondary">
                        <span data-testid="pending-detail-status" role="status" tabindex="-1">{{ $detail->statusLabel() }} {{ $saved_message }}</span>
                        @if ($detail->isOverdue($today))<span class="text-negative">· เกินกำหนด</span>@endif
                        @if ($detail->referenceCode !== '')<span>· {{ $detail->referenceCode }}</span>@endif
                    </div>
                </div>

                <dl class="flex flex-col gap-2 text-sm">
                    <dt class="text-text-secondary">ยอดเต็ม</dt><dd class="money min-w-0 text-end wrap-anywhere" data-testid="pending-detail-amount">{{ $satang::hero($detail->amountSatang) }}</dd>
                    <dt class="text-text-secondary">{{ $detail->direction === 'receivable' ? 'รับแล้ว' : 'จ่ายแล้ว' }}</dt><dd class="money min-w-0 text-end wrap-anywhere" data-testid="pending-detail-settled">{{ $satang::hero($detail->settledSatang - $paidTax) }}</dd>
                    @if ($paidTax > 0)
                        <dt class="text-text-secondary">ภาษีหัก ณ ที่จ่าย</dt><dd class="money min-w-0 text-end wrap-anywhere">{{ $satang::hero($paidTax) }}</dd>
                    @endif
                    <dt class="text-text-secondary">คงค้าง</dt><dd class="money min-w-0 text-end wrap-anywhere font-medium" data-testid="pending-detail-remaining">{{ $detail->status === 'cancelled' ? '—' : $satang::hero($detail->remainingSatang()) }}</dd>
                    @if ($detail->description !== '')
                        <dt class="text-text-secondary">หมายเหตุ</dt><dd class="wrap-anywhere">{{ $detail->description }}</dd>
                    @endif
                </dl>

                @if ($writable && $detail->isOpen())
                    <div class="flex flex-wrap gap-2">
                        <flux:button variant="primary" wire:click="openSettle({{ $detail->id }})" data-testid="pending-settle-btn">{{ $detail->direction === 'receivable' ? 'รับชำระ' : 'จ่าย' }}</flux:button>
                        <flux:button variant="outline" wire:click="openEdit({{ $detail->id }})" data-testid="pending-edit-btn">แก้ไข</flux:button>
                        <flux:button variant="ghost" wire:click="openCancel({{ $detail->id }})" data-testid="pending-cancel-btn">ยกเลิกรายการ</flux:button>
                    </div>
                @endif

                <div>
                    <flux:heading size="base" level="4">ประวัติการชำระ</flux:heading>
                    @if ($settlements === [])
                        <flux:text size="sm" class="mt-2 text-text-secondary">ยังไม่มีประวัติการชำระ</flux:text>
                    @else
                        <ul class="mt-3 flex flex-col gap-3" data-testid="pending-history">
                            @foreach ($settlements as $s)
                                <li class="flex flex-col gap-1 border-s-2 border-border-subtle ps-3 text-sm" wire:key="ps-{{ $s->id }}" data-testid="pending-history-{{ $s->id }}">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span>{{ $satang::thaiDate($s->effectiveDate) }}</span>
                                        <span class="text-text-secondary">{{ $s->statusLabel() }}</span>
                                        <span>{{ $s->accountName }}</span>
                                        <flux:button variant="ghost" :href="route('tenant.transactions', ['tenant' => $tenant->id, 'entry' => $s->transactionId])">เปิดรายการเงิน</flux:button>
                                    </div>
                                    <div class="money min-w-0 text-end wrap-anywhere {{ $s->isReversed() ? 'text-text-secondary line-through' : '' }}">{{ $satang::hero($s->cashSatang) }}@if ($s->whtSatang > 0) + ภาษี {{ $satang::hero($s->whtSatang) }}@endif</div>
                                    @if ($s->vatSatang !== null)
                                        <div class="text-xs text-text-secondary">{{ $s->vatSatang > 0 ? 'VAT '.$satang::hero($s->vatSatang) : 'VAT ไม่มี' }}</div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="mt-2 flex justify-end">
                    <flux:modal.close><flux:button variant="ghost" type="button" wire:click="closeDetail">ปิด</flux:button></flux:modal.close>
                </div>
            </div>
        @else
            <div class="flex flex-col gap-3">
                <flux:text>ไม่พบรายการนี้ในบัญชีของคุณ</flux:text>
                <flux:modal.close><flux:button variant="ghost" type="button" wire:click="closeDetail">ปิด</flux:button></flux:modal.close>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="pending-form" variant="flyout" class="w-full max-w-full! lg:max-w-lg! p-4! border-t-4 border-t-caution!" data-testid="pending-form">
        <form wire:submit="submitForm" class="flex flex-col gap-4">
            <div class="pe-12">
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1">{{ $editing ? 'แก้ไขรายการค้าง' : 'เพิ่มรายการค้าง' }}</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong></div>
            @error('form')<flux:callout variant="danger" data-danger icon="exclamation-triangle"><flux:text>{{ $message }}</flux:text></flux:callout>@enderror

            @if ($editing && $editing->settledSatang > 0)
                <div class="text-sm">{{ $editing->directionLabel() }} · {{ $editing->counterpartyName }} (ชำระบางส่วนแล้ว เปลี่ยนประเภทและคู่ค้าไม่ได้)</div>
            @else
                <flux:radio.group wire:model.live="form_direction" name="form_direction" variant="pills" label="ประเภท" data-wrap-group>
                    <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="receivable" label="รอรับ" />
                    <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="payable" label="รอจ่าย" />
                </flux:radio.group>
                @if ($contactCount > 20)
                    <flux:input wire:model.live.debounce.300ms="contactQuery" label="ค้นหาคู่ค้า" placeholder="พิมพ์ชื่อคู่ค้า" />
                @endif
                <flux:select wire:model.live="form_counterparty_id" name="form_counterparty_id" label="คู่ค้า" data-testid="pending-form-counterparty">
                    <option value="">เลือกคู่ค้า</option>
                    @foreach ($counterparties as $cp)
                        <option value="{{ $cp->id }}">{{ $cp->name }}</option>
                    @endforeach
                </flux:select>
            @endif

            <flux:input wire:model.live.debounce.300ms="form_amount" name="form_amount" label="ยอดเต็ม (฿)" type="text" inputmode="decimal" placeholder="0.00" data-testid="pending-form-amount" />
            <flux:input wire:model.live.debounce.300ms="form_expected_wht" name="form_expected_wht" label="ภาษีหัก ณ ที่จ่ายที่คาดไว้ (ไม่บังคับ)" type="text" inputmode="decimal" placeholder="เว้นว่าง = ไม่ระบุ" />
            @if ($form_expected_wht !== '' && $expected !== null && $expected >= 0 && $full > $expected)
                <flux:text>คาดว่าจะ{{ $form_direction === 'payable' ? 'จ่าย' : 'รับ' }}จริง <span class="money">{{ $satang::hero($full - $expected) }}</span></flux:text>
            @endif
            <flux:input wire:model.live="form_due_date" name="form_due_date" label="ครบกำหนด" type="date" data-testid="pending-form-due" />
            <flux:text>{{ $satang::thaiDate($form_due_date) }}</flux:text>
            <flux:input wire:model.live.debounce.300ms="form_reference_code" name="form_reference_code" label="อ้างอิง (ไม่บังคับ)" type="text" maxlength="40" />
            <flux:input wire:model.live.debounce.300ms="form_description" name="form_description" label="หมายเหตุ (ไม่บังคับ)" type="text" maxlength="200" />

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">ยกเลิก</flux:button></flux:modal.close>
                <span role="status" wire:loading wire:target="submitForm">กำลังบันทึก</span>
                <flux:button type="submit" wire:loading.attr="disabled" wire:target="submitForm" variant="primary" :disabled="! $writable" data-testid="pending-form-submit">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="pending-cancel" variant="flyout" class="w-full max-w-full! lg:max-w-lg! p-4! border-t-4 border-t-caution!" data-testid="pending-cancel">
        <form wire:submit="submitCancel" class="flex flex-col gap-4">
            <div class="pe-12">
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1">ยกเลิกรายการนี้</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong></div>
            @if ($cancelling)
                <div class="text-sm">
                    <div class="font-medium">{{ $cancelling->counterpartyName }} · {{ $cancelling->directionLabel() }} {{ $satang::hero($cancelling->remainingSatang()) }}</div>
                    @if ($cancelling->settledSatang > 0)
                        <div class="mt-1 text-text-secondary">เงินที่ชำระแล้วยังอยู่ในบัญชี ยอดที่เหลือจะไม่นับเป็นยอดค้าง</div>
                    @else
                        <div class="mt-1 text-text-secondary">ยกเลิกรายการนี้ ยอดจะไม่นับเป็นยอดค้าง</div>
                    @endif
                </div>
            @endif
            <flux:error name="cancel" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">ไม่ยกเลิก</flux:button></flux:modal.close>
                <span role="status" wire:loading wire:target="submitCancel">กำลังบันทึก</span>
                <flux:button type="submit" wire:loading.attr="disabled" wire:target="submitCancel" variant="primary" :disabled="! $writable" data-testid="pending-cancel-submit">ยืนยันยกเลิกรายการ</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="pending-settle" variant="flyout" class="w-full max-w-full! lg:max-w-lg! p-4! border-t-4 border-t-caution!" data-testid="pending-settle">
        <form wire:submit="submitSettle" class="flex flex-col gap-4">
            <div class="pe-12">
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1">{{ $settling?->direction === 'payable' ? 'บันทึกจ่าย' : 'บันทึกรับชำระ' }}</flux:heading>
            </div>
            @if ($settling)
                @if ($settling->direction !== $snapshot['direction'] || $settling->counterpartyId !== $snapshot['counterparty'])
                    <flux:text role="alert">ประเภทหรือคู่ค้าเปลี่ยนแล้ว ปิดหน้าต่างแล้วเปิดรายการใหม่เพื่อตรวจสอบ</flux:text>
                @endif
                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="pending-settle-echo-tenant">บันทึกเข้าบัญชี (● {{ $tenant->badgeLabel() }})</div>
                <flux:text>{{ $settling->counterpartyName }} · ครบกำหนด {{ $satang::thaiDate($settling->dueDate) }}</flux:text>
                <dl class="flex flex-col gap-1 text-sm">
                    <div class="flex flex-wrap justify-between gap-2"><dt>ยอดเต็ม</dt><dd class="money min-w-0 text-end wrap-anywhere">{{ $satang::hero($settling->amountSatang) }}</dd></div>
                    <div class="flex flex-wrap justify-between gap-2"><dt>คงค้าง</dt><dd class="money min-w-0 text-end wrap-anywhere">{{ $satang::hero($settling->remainingSatang()) }}</dd></div>
                </dl>
                <flux:input wire:model.live.debounce.300ms="cash" name="cash" label="{{ $settling->direction === 'payable' ? 'เงินที่จ่ายจริง (฿)' : 'เงินที่รับจริง (฿)' }}" type="text" inputmode="decimal" placeholder="0.00" data-testid="pending-settle-cash" />
                <flux:input wire:model.live.debounce.300ms="wht" name="wht" label="{{ $settling->direction === 'payable' ? 'ภาษีหัก ณ ที่จ่าย (ไม่บังคับ)' : 'ภาษีที่ลูกค้าหักไว้ (ไม่บังคับ)' }}" type="text" inputmode="decimal" placeholder="เว้นว่าง = ไม่ระบุ" data-testid="pending-settle-wht" />
                <div class="text-sm" aria-live="polite" data-testid="pending-settle-count">
                    @if ($left !== null)
                        @if ($tax > 0)
                            <div>นับเป็นยอดที่{{ $settling->direction === 'payable' ? 'จ่าย' : 'รับ' }} <span class="money">{{ $satang::hero($counted) }}</span></div>
                        @endif
                        @if ($left < 0)
                            เงินรวมภาษีเกินยอดคงค้าง {{ $satang::hero($settling->remainingSatang()) }}
                        @else
                            <div>คงค้างหลังบันทึก <span class="money">{{ $satang::hero($left) }}</span></div>
                            @if ($left > 0)
                                @if ($left === $settling->expectedWhtSatang - $paidTax - $tax)
                                    ยังคงค้าง {{ $satang::hero($left) }} ถ้าเป็นภาษีที่หักไว้ ให้ใส่ในช่องภาษีหัก ณ ที่จ่าย
                                @else
                                    ชำระบางส่วน จะคงค้าง {{ $satang::hero($left) }}
                                @endif
                            @endif
                        @endif
                    @endif
                </div>
                <div>
                    <flux:button type="button" variant="ghost" wire:click="$toggle('tax_open')" class="min-h-11! max-w-full whitespace-normal! text-start" aria-expanded="{{ $tax_open ? 'true' : 'false' }}" data-testid="pending-vat-toggle">
                        {{ $tax_open ? '▾' : '▸' }} VAT {{ $vat === '' ? '(ไม่บังคับ)' : ($vatAmount === null ? 'ตรวจยอด VAT' : ($vatAmount === 0 ? 'ไม่มี' : $satang::hero($vatAmount))) }}
                    </flux:button>
                    @if ($tax_open)
                        <div class="mt-3 flex flex-col gap-3 rounded-lg border border-border-subtle p-3">
                            <flux:input wire:model.live.debounce.300ms="vat" name="vat" label="VAT ของการชำระครั้งนี้ (฿)" type="text" inputmode="decimal" placeholder="ว่าง = ไม่ระบุ, 0 = ไม่มี VAT" data-testid="pending-vat" />
                            <flux:text size="sm" class="text-text-secondary">รวมอยู่ในยอดเต็มแล้ว ไม่เปลี่ยนเงินที่{{ $settling->direction === 'payable' ? 'จ่าย' : 'รับ' }}หรือยอดคงค้าง ว่าง = ไม่ระบุ, 0 = ไม่มี VAT
                                @if ($left > 0) ใส่เฉพาะ VAT ของการชำระครั้งนี้ ไม่ใช่ทั้งบิล @endif</flux:text>
                        </div>
                    @endif
                </div>
                <flux:select wire:model.live="settlement_account_id" name="settlement_account_id" label="บัญชีเงินจริง" data-testid="pending-settle-account">
                    <option value="">เลือกบัญชีเงินจริง</option>
                    @foreach ($accounts as $acc)
                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $satang::hero($acc->balanceSatang) }})</option>
                    @endforeach
                </flux:select>
                <flux:input wire:model.live="settlement_date" name="settlement_date" label="{{ $settling->direction === 'payable' ? 'วันที่จ่าย' : 'วันที่รับ' }}" type="date" />
                <flux:text>{{ $satang::thaiDate($settlement_date) }}</flux:text>
                <flux:input wire:model.live.debounce.300ms="settlement_description" name="settlement_description" label="หมายเหตุ (ไม่บังคับ)" type="text" maxlength="200" />
                @if ($account)
                    <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="pending-settle-balance">
                        <div>{{ $account->name }}</div>
                        @if ($cashAmount > 0)
                            <div class="money text-end">{{ $satang::hero($account->balanceSatang) }} → {{ $satang::hero($account->balanceSatang + ($settling->direction === 'payable' ? -$cashAmount : $cashAmount)) }}</div>
                        @endif
                    </div>
                @endif
                @if ($settling->direction === 'payable')
                    <flux:text size="sm" class="text-text-secondary">เป็นการบันทึกเงินที่จ่ายไปแล้ว เสมียนไม่ได้โอนเงินให้</flux:text>
                @endif
            @endif
            @if ($readError)<flux:text>{{ $readError }}</flux:text>@endif
            <div wire:loading wire:target="submitSettle" role="status">กำลังบันทึก</div>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button">ยกเลิก</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" :disabled="! $writable || ! $settling?->isOpen() || $left < 0 || $settling->direction !== ($snapshot['direction'] ?? null) || $settling->counterpartyId !== ($snapshot['counterparty'] ?? null)" data-testid="pending-settle-submit">{{ $settling?->direction === 'payable' ? 'บันทึกจ่าย' : 'บันทึกรับชำระ' }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
