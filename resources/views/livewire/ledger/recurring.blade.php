<div class="flex min-w-0 flex-col gap-5 wrap-anywhere [&_[data-flux-button]]:h-auto! [&_[data-flux-button]]:max-w-full [&_[data-flux-button]]:whitespace-normal! [&_[data-flux-button]]:min-h-11 [&_button]:min-h-11 [&_button]:min-w-11 [&_input]:min-h-11 [&_select]:min-h-11"
    data-testid="recurring-surface" x-data
    x-on:recurring-invalid="$nextTick(() => $el.querySelector('dialog[open] [name=' + $event.detail.field + ']')?.focus())"
    x-on:modal-show.window="if ($event.detail?.name === 'recurring-form') $nextTick(() => $el.querySelector('dialog[data-modal=recurring-form] [autofocus]')?.focus())">
    @if ($saved_message || $error_message)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded border border-border-control bg-surface-raised px-3 py-2 text-sm" role="status" data-testid="recurring-message">
            <span class="min-w-0 wrap-anywhere">{{ $saved_message ?? $error_message }}</span>
            <div class="flex flex-wrap items-center gap-2">
                @if ($saved_message && str_contains($saved_message, 'สร้างรายการรอจ่าย'))
                    <flux:link :href="route('tenant.pending', ['tenant' => $tenant->id, 'direction' => 'payable'])" wire:navigate>ดูในรอรับ / รอจ่าย</flux:link>
                @endif
                <flux:button variant="ghost" wire:click="dismissMessage" class="h-auto! min-h-11 min-w-11 lg:min-h-8 lg:min-w-0">ปิด</flux:button>
            </div>
        </div>
    @endif

    @if ($readError === null)
        {{-- Summary strip (DESIGN §4.9), 1 column on mobile / lg:grid-cols-3 --}}
        <div class="grid grid-cols-1 gap-3 lg:grid-cols-3" data-testid="recurring-summary">
            <flux:card size="sm" :highlight="false" class="bg-surface-raised! dark:bg-surface-raised! border-border-subtle! shadow-none!">
                <flux:text size="sm" class="text-text-secondary">บิลทั้งหมด</flux:text>
                <div class="mt-1 text-lg font-medium">{{ count($schedules) }} รายการ</div>
            </flux:card>
            <flux:card size="sm" :highlight="false" class="bg-surface-raised! dark:bg-surface-raised! border-border-subtle! shadow-none!">
                <flux:text size="sm" class="text-text-secondary">เปิดใช้งาน</flux:text>
                <div class="mt-1 text-lg font-medium">{{ $activeCount }} รายการ</div>
            </flux:card>
            <flux:card size="sm" :highlight="false" class="bg-surface-raised! dark:bg-surface-raised! border-border-subtle! shadow-none!">
                <flux:text size="sm" class="text-text-secondary">ยอดต่อเดือนที่เปิดใช้งาน</flux:text>
                <div class="mt-1 min-w-0 wrap-anywhere">
                    <span class="money wrap-normal" aria-hidden="true">{{ $satang::hero($monthlyTotalSatang) }}</span>
                    <span class="sr-only">{{ $satang::hero($monthlyTotalSatang) }}</span>
                </div>
            </flux:card>
        </div>
    @endif

    {{-- Header actions: single primary + outline trigger, wraps at 360px 200% --}}
    @if ($writable && ! $readError)
        <div class="flex flex-wrap items-center gap-2" data-testid="recurring-actions">
            <flux:button variant="primary" icon="plus" wire:click="openCreate" class="h-auto! min-h-11 min-w-11 grow whitespace-normal! lg:grow-0" data-testid="recurring-create-btn">เพิ่ม</flux:button>
            <flux:button variant="outline" wire:click="generateThisMonth" wire:loading.attr="disabled" wire:target="generateThisMonth" class="h-auto! min-h-11 min-w-11 grow border-border-control! whitespace-normal! lg:grow-0" data-testid="recurring-generate-btn">สร้างงวดเดือนนี้</flux:button>
            <span role="status" wire:loading wire:target="generateThisMonth" class="text-sm text-text-secondary">กำลังสร้างงวด</span>
        </div>
    @endif

    <div wire:loading.delay wire:target="$refresh">
        <flux:skeleton.group animate="pulse"><flux:skeleton.line /><flux:skeleton.line /></flux:skeleton.group>
    </div>

    @if ($readError !== null)
        <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="โหลดรายการไม่สำเร็จ" data-testid="recurring-error">
            <flux:text>{{ $readError }}</flux:text>
            <flux:button variant="ghost" wire:click="$refresh" class="mt-2 h-auto! min-h-11 min-w-11 lg:min-h-8 lg:min-w-0">ลองอีกครั้ง</flux:button>
        </flux:callout>
    @elseif ($schedules === [])
        <flux:card body="divided" :highlight="false" class="bg-surface-raised! dark:bg-surface-raised! border-border-subtle! shadow-none! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]" data-testid="recurring-empty">
            <flux:card.body>
                <div class="flex flex-col gap-2">
                    <flux:heading size="base" level="2">ยังไม่มีบิลประจำ</flux:heading>
                    <flux:text size="sm" class="text-text-secondary">เพิ่มค่าเช่า ค่าเน็ต หรือรายจ่ายประจำเดือน เพื่อให้ระบบสร้างรายการรอจ่ายให้อัตโนมัติ</flux:text>
                    @if ($writable)
                        <div class="mt-2"><flux:button variant="primary" icon="plus" wire:click="openCreate" class="h-auto! min-h-11 whitespace-normal!" data-testid="recurring-empty-create">เพิ่มบิลประจำแรก</flux:button></div>
                    @endif
                </div>
            </flux:card.body>
        </flux:card>
    @else
        {{-- One single table for every viewport (DESIGN §4.3 / §4.9) --}}
        <flux:card body="divided" :highlight="false" class="bg-surface-raised! dark:bg-surface-raised! border-border-subtle! shadow-none! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]" data-testid="recurring-card">
            <flux:card.body>
                <flux:table bleed class="w-full whitespace-normal! wrap-anywhere" data-testid="recurring-table">
                    <flux:table.columns>
                        <flux:table.column class="lg:w-2/5">รายการ</flux:table.column>
                        <flux:table.column class="hidden lg:table-cell">รอบ</flux:table.column>
                        <flux:table.column class="hidden lg:table-cell">ครั้งถัดไป</flux:table.column>
                        <flux:table.column align="end" class="hidden lg:table-cell">ยอด</flux:table.column>
                        <flux:table.column align="end" class="hidden lg:table-cell">ใช้งาน</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($schedules as $schedule)
                            @php
                                $next = $schedule->active ? $schedule->nextDueDate($today) : null;
                            @endphp
                            <flux:table.row wire:key="rec-{{ $schedule->id }}-{{ $schedule->amountSatang }}-{{ $schedule->active ? 1 : 0 }}" data-testid="recurring-row-{{ $schedule->id }}">
                                <flux:table.cell variant="strong">
                                    <div class="flex min-w-0 flex-wrap gap-x-3">
                                        <div class="min-w-0 flex-1 basis-24 wrap-anywhere">
                                            @if ($writable)
                                                <flux:link as="button" variant="ghost" wire:click="openEdit({{ $schedule->id }})" class="inline-flex min-h-11 min-w-11 items-center text-start wrap-anywhere lg:min-h-0 lg:min-w-0" data-testid="recurring-name-{{ $schedule->id }}">{{ $schedule->name }}</flux:link>
                                            @else
                                                <span class="wrap-anywhere">{{ $schedule->name }}</span>
                                            @endif
                                            <div class="text-sm text-text-secondary lg:hidden">
                                                {{ $next !== null ? 'ครั้งถัดไป '.$satang::thaiDate($next) : 'ปิดใช้งาน' }} · {{ $schedule->repeatLabel() }}
                                            </div>
                                        </div>
                                        <span wire:key="rec-mobile-amount-{{ $schedule->id }}-{{ $schedule->amountSatang }}" class="ms-auto min-w-0 max-w-full text-end lg:hidden">
                                            <span class="money wrap-normal" aria-hidden="true">{{ $satang::hero($schedule->amountSatang) }}</span>
                                            <span class="sr-only">{{ $satang::hero($schedule->amountSatang) }}</span>
                                        </span>
                                    </div>
                                    <div class="mt-1 flex items-end justify-end lg:hidden">
                                        <flux:field variant="inline" class="items-center">
                                            <flux:switch wire:change="toggle({{ $schedule->id }}, $event.target.checked)" :checked="$schedule->active" :disabled="! $writable" :aria-label="'ใช้งาน '.$schedule->name" class="after:absolute after:-inset-x-1.5 after:-inset-y-3 border border-border-control! dark:border-border-control! lg:after:hidden" data-testid="recurring-switch-{{ $schedule->id }}" />
                                        </flux:field>
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="hidden lg:table-cell">{{ $schedule->repeatLabel() }}</flux:table.cell>
                                <flux:table.cell class="hidden lg:table-cell">{{ $next !== null ? $satang::thaiDate($next) : 'ปิดใช้งาน' }}</flux:table.cell>
                                <flux:table.cell align="end" class="hidden lg:table-cell">
                                    <span wire:key="rec-lg-amount-{{ $schedule->id }}-{{ $schedule->amountSatang }}">
                                        <span class="money wrap-normal" aria-hidden="true">{{ $satang::hero($schedule->amountSatang) }}</span>
                                        <span class="sr-only">{{ $satang::hero($schedule->amountSatang) }}</span>
                                    </span>
                                </flux:table.cell>
                                <flux:table.cell align="end" class="hidden lg:table-cell">
                                    <flux:field variant="inline" class="items-center justify-end">
                                        <flux:switch wire:change="toggle({{ $schedule->id }}, $event.target.checked)" :checked="$schedule->active" :disabled="! $writable" :aria-label="'ใช้งาน '.$schedule->name" class="after:absolute after:-inset-x-1.5 after:-inset-y-3 border border-border-control! dark:border-border-control! lg:after:hidden" data-testid="recurring-switch-lg-{{ $schedule->id }}" />
                                    </flux:field>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card.body>
            <flux:card.body class="border-t border-border-subtle">
                <flux:text size="sm" class="text-text-secondary" data-testid="recurring-caption">ระบบสร้าง "รอจ่าย" ให้ล่วงหน้าทุกเดือน ไม่สร้างซ้ำ</flux:text>
            </flux:card.body>
        </flux:card>
    @endif

    <flux:modal name="recurring-form" class="p-4! lg:p-6! min-w-0 max-w-[min(32rem,calc(100vw-32px))] [&_[data-flux-modal-close]_button]:size-11! bg-surface-raised! dark:bg-surface-raised!" data-testid="recurring-form">
        <form wire:submit="submitForm" class="flex flex-col gap-4">
            <div class="pe-12">
                <flux:subheading size="sm">{{ $editing ? 'แก้ไขบิลประจำ' : 'เพิ่มบิลประจำ' }}</flux:subheading>
                <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1 wrap-anywhere">{{ $editing ? 'แก้ไข '.$editing->name : 'เพิ่มบิลประจำ' }}</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm wrap-anywhere" data-testid="recurring-form-tenant">บันทึกเข้าบัญชี (● {{ $tenant->badgeLabel() }})</div>
            <flux:text size="sm" class="text-text-secondary">การแก้ไขมีผลกับงวดถัดไป ไม่เปลี่ยนรายการรอจ่ายที่สร้างไปแล้ว</flux:text>
            @error('form')<flux:callout variant="danger" data-danger icon="exclamation-triangle"><flux:text>{{ $message }}</flux:text></flux:callout>@enderror

            <flux:input wire:model.live.debounce.300ms="form_name" name="form_name" label="ชื่อรายการ" type="text" maxlength="200" class:input="h-auto! min-h-11 text-base! lg:min-h-10 lg:text-sm!" data-testid="recurring-form-name" />

            <flux:input wire:model.live.debounce.300ms="form_amount" name="form_amount" label="ยอดเงิน (฿)" type="text" inputmode="decimal" placeholder="0.00" class:input="h-auto! min-h-11 text-base! lg:min-h-10 lg:text-sm!" data-testid="recurring-form-amount" />

            <flux:radio.group wire:model.live="form_repeat_mode" name="form_repeat_mode" variant="pills" label="รูปแบบรอบ" data-wrap-group>
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="day" label="ทุกเดือนวันที่" :accent="false" data-testid="recurring-mode-day" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="end_of_month" label="สิ้นเดือน" :accent="false" data-testid="recurring-mode-eom" />
            </flux:radio.group>

            @if ($form_repeat_mode !== 'end_of_month')
                <flux:input wire:model.live="form_day_of_month" name="form_day_of_month" label="วันที่ของเดือน (1–31)" type="text" inputmode="numeric" maxlength="2" class:input="h-auto! min-h-11 text-base! lg:min-h-10 lg:text-sm!" data-testid="recurring-form-day" />
                <flux:text size="sm" class="text-text-secondary">เดือนที่ไม่มีวันนี้ใช้วันสุดท้ายของเดือน</flux:text>
            @endif

            @if ($contactCount > 20)
                <flux:input wire:model.live.debounce.300ms="contactQuery" label="ค้นหาคู่ค้า" placeholder="พิมพ์ชื่อคู่ค้า" class:input="h-auto! min-h-11 text-base! lg:min-h-10 lg:text-sm!" />
            @endif
            <flux:select wire:model.live="form_counterparty_id" name="form_counterparty_id" label="คู่ค้า (ไม่บังคับ)" class="w-full min-w-0 h-auto! min-h-11 text-base! lg:min-h-10 lg:text-sm!" data-testid="recurring-form-counterparty">
                <option value="">ไม่ผูกคู่ค้า</option>
                @foreach ($counterparties as $cp)
                    <option value="{{ $cp->id }}">{{ $cp->name }}{{ $cp->isArchived() ? ' (เก็บถาวร)' : '' }}</option>
                @endforeach
            </flux:select>

            <div class="rounded-lg border border-border-subtle px-3 py-2 text-sm" data-testid="recurring-form-preview">
                <div>งวดแรกที่จะสร้าง <strong>{{ $previewNextDue !== null ? $satang::thaiDate($previewNextDue) : '—' }}</strong></div>
                <div class="mt-1 text-text-secondary">วันครบกำหนดแรกที่ไม่ก่อนวันนี้ในเขตเวลา Asia/Bangkok</div>
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost" type="button" class="h-auto! min-h-11 min-w-11 grow whitespace-normal! lg:grow-0">ยกเลิก</flux:button></flux:modal.close>
                <span role="status" wire:loading wire:target="submitForm">กำลังบันทึก</span>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="submitForm" :disabled="! $writable" class="h-auto! min-h-11 min-w-11 grow whitespace-normal! lg:grow-0" data-testid="recurring-form-submit">บันทึก</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
