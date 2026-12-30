<div data-testid="transactions-surface" x-data
     x-init="const entry = new URLSearchParams(location.search).get('entry'); if (/^[1-9][0-9]{0,14}$/.test(entry)) $wire.openDetail(Number(entry))"
     x-on:record-open.window="if ($wire.writable && window.moneyWrites?.canOpen()) { $wire.openRecord('income'); }">
    {{-- Filters (W-04) --}}
    <div class="mb-4 flex flex-col gap-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <flux:input wire:model.live.debounce.300ms="q" placeholder="ค้นหารายการ คู่ค้า…" icon="magnifying-glass" aria-label="ค้นหารายการ" data-testid="filter-q" />
            <flux:input wire:model.live="from" type="date" aria-label="วันที่เริ่มต้น" data-testid="filter-from" />
            <flux:input wire:model.live="to" type="date" aria-label="วันที่สิ้นสุด" data-testid="filter-to" />
            <flux:select wire:model.live="account_id" aria-label="กรองตามบัญชี" data-testid="filter-account">
                <option value="">ทุกบัญชี</option>
                @foreach ($allAccounts as $acc)
                    <option value="{{ $acc->id }}">{{ $acc->name }}@if ($acc->isClosed()) (ปิดแล้ว)@endif</option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="กรองตามชนิด">
                @foreach (['' => 'ทั้งหมด', 'income' => 'รับ', 'expense' => 'จ่าย', 'transfer' => 'โอน', 'reversal' => 'กลับรายการ'] as $val => $label)
                    <button type="button" wire:click="$set('type', '{{ $val }}')" data-testid="filter-type-{{ $val === '' ? 'all' : $val }}" aria-pressed="{{ $type === $val ? 'true' : 'false' }}"
                        class="rounded-full border px-3 py-1 text-xs {{ $type === $val ? 'border-action bg-action text-on-action' : 'border-border-control text-text-secondary' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
            <div class="flex items-center gap-2 text-xs text-text-secondary">
                <span data-testid="result-count">ทั้งหมด {{ $result['total'] }} รายการ</span>
                @if ($filtersActive)
                    <button type="button" wire:click="clearFilters" class="underline" data-testid="clear-filters">ล้างตัวกรอง</button>
                @endif
            </div>
        </div>
    </div>

    {{-- Loading skeleton while filters/page fetch --}}
    <div wire:loading.delay.short data-testid="transactions-skeleton" class="flex flex-col gap-3">
        <flux:card class="dark:bg-surface-raised!">
            <flux:skeleton.group animate="pulse" class="flex flex-col gap-3">
                <flux:skeleton.line class="w-1/3" />
                <flux:skeleton.line class="w-2/3" />
                <flux:skeleton.line class="w-1/2" />
            </flux:skeleton.group>
        </flux:card>
    </div>

    <div wire:loading.remove.delay.short>
        @if ($readError !== null)
            <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="โหลดรายการไม่สำเร็จ" data-testid="transactions-error">
                <flux:text>{{ $readError }}</flux:text>
                <flux:button variant="ghost" size="sm" wire:click="$refresh" class="mt-2">ลองอีกครั้ง</flux:button>
            </flux:callout>
        @elseif ($result['items'] === [] && $result['total'] === 0 && $filtersActive)
            <flux:card class="dark:bg-surface-raised!" data-testid="filter-empty">
                <flux:text>ไม่พบรายการตามเงื่อนไขนี้</flux:text>
                <div class="mt-3">
                    <flux:button variant="outline" size="sm" wire:click="clearFilters">ล้างตัวกรอง</flux:button>
                </div>
            </flux:card>
        @elseif ($result['items'] === [])
            <flux:card class="dark:bg-surface-raised!" data-testid="transactions-empty">
                <flux:text>ยังไม่มีรายการ</flux:text>
                @if ($writable)
                    <div class="mt-3">
                        <flux:button variant="primary" icon="plus" wire:click="openRecord('income')" class="h-auto! min-h-10 max-w-full whitespace-normal! py-2">บันทึกรายการแรก</flux:button>
                    </div>
                @endif
            </flux:card>
        @else
            {{-- Desktop table (md and up) --}}
            <flux:card class="hidden lg:block dark:bg-surface-raised!">
                <flux:table class="w-full" style="table-layout: fixed">
                    <flux:table.columns>
                        <flux:table.column class="w-[7.5rem]">วันที่</flux:table.column>
                        <flux:table.column>รายการ</flux:table.column>
                        <flux:table.column class="w-[10rem]">บัญชี</flux:table.column>
                        <flux:table.column align="end" class="w-[10.5rem]">ยอด</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($result['items'] as $tx)
                            @php $isRev = $tx->isReversed(); $neg = $tx->signedSatang < 0; @endphp
                            <flux:table.row wire:key="tx-row-{{ $tx->id }}" data-testid="tx-row-{{ $tx->id }}" data-tx-id="{{ $tx->id }}" class="cursor-pointer" wire:click="openDetail({{ $tx->id }})">
                                <flux:table.cell class="whitespace-nowrap">{{ \App\Domain\Ledger\Satang::thaiDate($tx->effectiveDate) }}</flux:table.cell>
                                <flux:table.cell class="min-w-0">
                                    <div class="flex min-w-0 flex-col">
                                        <span class="flex min-w-0 items-baseline gap-1 {{ $isRev ? 'text-text-secondary line-through' : '' }}">
                                            <span class="min-w-0 truncate">{{ $tx->description !== '' ? $tx->description : $tx->kindLabel() }}</span>
                                        </span>
                                        <span class="mt-0.5 flex flex-wrap items-center gap-1 text-xs text-text-secondary">
                                            <span>{{ $tx->kindLabel() }}</span>
                                            @if ($tx->bucketName)
                                                <span>· กระเป๋า {{ $tx->bucketName }}</span>
                                            @endif
                                            @if ($tx->counterpartyName)
                                                <span data-testid="tx-counterparty-{{ $tx->id }}">· {{ $tx->counterpartyName }}</span>
                                            @endif
                                            @if ($tx->reversesId !== null)
                                                <span>· กลับรายการ #{{ $tx->reversesId }}</span>
                                            @endif
                                        </span>
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell class="min-w-0">
                                    @php $route = $tx->transferRoute(); @endphp
                                    <span class="block truncate" title="{{ $route ?? $tx->accountName }}">{{ $route ?? $tx->accountName }}</span>
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    <div class="flex flex-col items-end">
                                        <span class="money whitespace-nowrap {{ $isRev ? 'line-through text-text-secondary' : ($neg ? 'text-negative' : 'text-positive') }}"
                                            data-testid="tx-amount-{{ $tx->id }}"
                                            aria-label="{{ \App\Domain\Ledger\Satang::aria($tx->signedSatang) }}">{{ \App\Domain\Ledger\Satang::signed($tx->signedSatang) }}</span>
                                        @if ($tx->isReversed())
                                            <span class="mt-0.5 whitespace-nowrap text-xs text-text-secondary" data-testid="tx-reversed-tag-{{ $tx->id }}">กลับรายการแล้ว</span>
                                        @endif
                                        @if ($tx->hasTax())
                                            <span class="money mt-0.5 whitespace-nowrap text-xs text-text-secondary" data-testid="tx-tax-{{ $tx->id }}">VAT {{ $tx->vatSatang !== null ? \App\Domain\Ledger\Satang::toDisplay($tx->vatSatang) : '—' }} · WHT {{ $tx->whtSatang !== null ? \App\Domain\Ledger\Satang::toDisplay($tx->whtSatang) : '—' }}</span>
                                        @endif
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card>

            {{-- Mobile 2-line list (< md) --}}
            <div class="flex flex-col gap-3 lg:hidden">
                @foreach ($result['items'] as $tx)
                    @php $isRev = $tx->isReversed(); $neg = $tx->signedSatang < 0; @endphp
                    <button type="button" wire:key="tx-mobile-{{ $tx->id }}" data-testid="tx-mobile-{{ $tx->id }}" wire:click="openDetail({{ $tx->id }})"
                        class="flex w-full items-start justify-between gap-3 rounded-xl border border-border-subtle bg-surface-raised p-3 text-start">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium {{ $isRev ? 'line-through text-text-secondary' : '' }}">{{ $tx->description !== '' ? $tx->description : $tx->kindLabel() }}</div>
                            <div class="mt-0.5 text-xs text-text-secondary">{{ \App\Domain\Ledger\Satang::thaiDate($tx->effectiveDate) }} · {{ $tx->kindLabel() }} · {{ $tx->transferRoute() ?? $tx->accountName }}@if ($tx->counterpartyName) · {{ $tx->counterpartyName }}@endif</div>
                            @if ($tx->isReversed())
                                <div class="mt-1 text-xs text-text-secondary">กลับรายการแล้ว</div>
                            @endif
                        </div>
                        <div class="flex shrink-0 flex-col items-end">
                            <span class="money whitespace-nowrap text-sm {{ $isRev ? 'line-through text-text-secondary' : ($neg ? 'text-negative' : 'text-positive') }}"
                                aria-label="{{ \App\Domain\Ledger\Satang::aria($tx->signedSatang) }}">{{ \App\Domain\Ledger\Satang::signed($tx->signedSatang) }}</span>
                            @if ($tx->hasTax())
                                <span class="money mt-0.5 whitespace-nowrap text-xs text-text-secondary">VAT {{ $tx->vatSatang !== null ? \App\Domain\Ledger\Satang::toDisplay($tx->vatSatang) : '—' }} · WHT {{ $tx->whtSatang !== null ? \App\Domain\Ledger\Satang::toDisplay($tx->whtSatang) : '—' }}</span>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>

            @if ($result['lastPage'] > 1)
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <span class="text-text-secondary">หน้า {{ $result['page'] }} จาก {{ $result['lastPage'] }}</span>
                    <div class="flex gap-2">
                        <flux:button size="sm" variant="ghost" icon="chevron-left" :disabled="$result['page'] <= 1" wire:click="goToPage({{ $result['page'] - 1 }})">ก่อนหน้า</flux:button>
                        <flux:button size="sm" variant="ghost" icon-trailing="chevron-right" :disabled="$result['page'] >= $result['lastPage']" wire:click="goToPage({{ $result['page'] + 1 }})">ถัดไป</flux:button>
                    </div>
                </div>
            @endif
        @endif
    </div>

    {{-- Detail flyout (W-04): full record + origin + กลับรายการ only --}}
    <flux:modal name="tx-detail" variant="flyout" position="right" class="w-full max-w-md dark:bg-surface-raised! dark:border-s-border-subtle!" data-testid="tx-detail">
        <x-write-outcome />
        @if ($detail)
            @php $d = $detail['transaction']; $sib = $detail['sibling']; @endphp
            <div class="flex flex-col gap-4" data-testid="tx-detail-body">
                <div class="pe-8">
                    <flux:subheading size="sm">รายละเอียดรายการ #{{ $d->id }}</flux:subheading>
                    <flux:heading size="lg" level="3" class="mt-1">{{ $d->description !== '' ? $d->description : $d->kindLabel() }}</flux:heading>
                </div>

                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                    บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
                </div>

                <dl class="grid grid-cols-1 lg:grid-cols-[7rem_minmax(0,1fr)] wrap-anywhere gap-x-3 gap-y-2 text-sm">
                    <dt class="text-text-secondary">ชนิด</dt><dd>{{ $d->kindLabel() }}@if ($d->isReversed()) · <span class="text-text-secondary">กลับรายการแล้ว</span>@endif</dd>
                    <dt class="text-text-secondary">บัญชี</dt><dd>{{ $d->transferRoute() ?? $d->accountName }}</dd>
                    @if ($d->counterpartyName)
                        <dt class="text-text-secondary">คู่ค้า</dt><dd data-testid="tx-detail-counterparty">{{ $d->counterpartyName }}</dd>
                    @endif
                    <dt class="text-text-secondary">ยอด</dt><dd><span class="money wrap-anywhere {{ $d->isReversed() ? 'line-through text-text-secondary' : ($d->signedSatang < 0 ? 'text-negative' : 'text-positive') }}">{{ \App\Domain\Ledger\Satang::signed($d->signedSatang) }}</span></dd>
                    <dt class="text-text-secondary">วันที่มีผล</dt><dd>{{ \App\Domain\Ledger\Satang::thaiDate($d->effectiveDate) }}</dd>
                    @if ($d->bucketName)
                        <dt class="text-text-secondary">กระเป๋าจัดสรร</dt><dd>{{ $d->bucketName }}</dd>
                    @endif
                    @if ($d->kind !== 'transfer')
                        <dt class="text-text-secondary">VAT</dt><dd class="money">{{ $d->vatSatang !== null ? '฿ '.\App\Domain\Ledger\Satang::toDisplay($d->vatSatang) : '—' }}</dd>
                        <dt class="text-text-secondary">WHT</dt><dd class="money">{{ $d->whtSatang !== null ? '฿ '.\App\Domain\Ledger\Satang::toDisplay($d->whtSatang) : '—' }}</dd>
                    @endif
                    <dt class="text-text-secondary">ที่มา</dt><dd>{{ $d->source === 'pending_settlement' ? 'ชำระรายการค้าง' : 'มือ (manual)' }}</dd>
                    @if ($d->reversesId !== null)
                        <dt class="text-text-secondary">กลับรายการของ</dt><dd>รายการ #{{ $d->reversesId }}@if ($detail['reverses']) · {{ $detail['reverses']->description }}@endif</dd>
                    @endif
                    @if ($detail['reversedBy'])
                        <dt class="text-text-secondary">ถูกกลับโดย</dt><dd>รายการ #{{ $detail['reversedBy']->id }}</dd>
                    @endif
                    @if ($sib)
                        <dt class="text-text-secondary">ขาอีกด้าน</dt><dd>#{{ $sib->id }} · {{ $sib->accountName }} {{ \App\Domain\Ledger\Satang::signed($sib->signedSatang) }}</dd>
                    @endif
                    @if ($d->taxEventId)
                        <dt class="text-text-secondary">รหัสเหตุการณ์ภาษี</dt><dd class="break-all text-xs">{{ $d->taxEventId }}</dd>
                    @endif
                </dl>

                <div class="mt-2 flex flex-wrap justify-end gap-2">
                    @if ($writable && ! $d->isReversed() && $d->kind !== 'reversal')
                        <flux:button variant="outline" icon="arrow-uturn-left" wire:click="openReverse({{ $d->id }})" data-testid="detail-reverse-btn">กลับรายการ</flux:button>
                    @endif
                    @if ($writable && $d->isReversed() && $d->source === 'pending_settlement')
                        <flux:button variant="primary" :href="route('tenant.pending', ['tenant' => $tenant->id, 'direction' => $d->kind === 'income' ? 'receivable' : 'payable'])">ไปที่รายการค้าง</flux:button>
                    @elseif ($writable && $d->isReversed())
                        <flux:button variant="primary" icon="plus" wire:click="recordAgain({{ $d->id }})" data-testid="detail-record-again-btn">บันทึกใหม่จากรายการนี้</flux:button>
                    @endif
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">ปิด</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @else
            <div class="flex flex-col gap-3">
                <flux:text>ไม่พบรายการนี้ในบัญชีของคุณ</flux:text>
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ปิด</flux:button>
                </flux:modal.close>
            </div>
        @endif
    </flux:modal>

    {{-- Reverse confirm modal --}}
    <flux:modal name="tx-reverse" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form data-money="submitReverse" data-request="{{ $reverseRequest }}" data-ws-draft x-on:submit.prevent class="flex flex-col gap-4">
            <x-write-outcome />
            <div data-money-fields class="flex min-w-0 flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">กลับรายการ</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            @if ($reversing)
                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="reverse-echo">
                    <div>{{ $reversing->kindLabel() }} · {{ $reversing->description !== '' ? $reversing->description : $reversing->kindLabel() }}</div>
                    <div class="mt-1">{{ $reversing->accountName }}@if ($reversing->counterpartAccountName) ↔ {{ $reversing->counterpartAccountName }}@endif</div>
                    <div class="mt-1">ยอดเดิม <span class="money">{{ \App\Domain\Ledger\Satang::signed($reversing->signedSatang) }}</span> → สร้างรายการกลับที่ผูกกับ #{{ $reversing->id }} (รายการเดิมไม่ถูกลบ)</div>
                </div>
                @if ($pendingPreview)
                    <div class="wrap-anywhere text-sm" data-testid="pending-reversal-preview">
                        @if ($pendingPreview['item']->status === 'cancelled')
                            รายการค้างที่ยกเลิกแล้วจะไม่กลับมาเป็นยอดค้าง
                        @else
                            คงค้างของ {{ $pendingPreview['item']->counterpartyName }} จะกลับเป็น <span class="money">{{ \App\Domain\Ledger\Satang::hero($pendingPreview['remaining']) }}</span>
                        @endif
                        @if ($reversing->whtSatang)
                            <div>ภาษีหัก ณ ที่จ่าย {{ \App\Domain\Ledger\Satang::hero($reversing->whtSatang) }} ถูกกลับด้วย</div>
                        @endif
                        @if ($reversing->vatSatang !== null)
                            <div>VAT {{ \App\Domain\Ledger\Satang::hero($reversing->vatSatang) }} ถูกกลับด้วย</div>
                        @endif
                    </div>
                @endif
                <flux:input wire:model="reversal_date" label="วันที่มีผลของรายการกลับ" type="date" />
            @endif
            <flux:error name="reversal" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="$tenant->readOnly() || $reverseRequest === ''">ยืนยันกลับรายการ</flux:button>
            </div>
            </div>
        </form>
    </flux:modal>

    {{-- W-05 record form --}}
    <flux:modal name="record-entry" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form data-money="submitRecord" data-request="{{ $recordRequest }}" data-ws-draft x-on:submit.prevent class="flex flex-col gap-4">
            <x-write-outcome />
            <div data-money-fields class="flex min-w-0 flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">บันทึกรายการ</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="record-echo-tenant">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>

            @if (! $writable)
                <flux:callout data-info variant="warning" icon="exclamation-triangle" data-testid="record-readonly-callout">
                    <flux:text>บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว บันทึกรายการไม่ได้</flux:text>
                </flux:callout>
            @endif
            @error('record')
                <flux:callout variant="danger" data-danger icon="exclamation-triangle" data-testid="record-error-callout">
                    <flux:text>{{ $message }}</flux:text>
                </flux:callout>
            @enderror

            <flux:radio.group wire:model.live="entry_type" variant="segmented" label="ชนิดรายการ" data-testid="entry-type" data-wrap-group>
                <flux:radio value="income" label="รับ" />
                <flux:radio value="expense" label="จ่าย" />
                <flux:radio value="transfer" label="โอน" />
            </flux:radio.group>

            <flux:input wire:model.live.debounce.300ms="amount" label="{{ $entry_type === 'transfer' ? 'ยอดโอน (฿)' : 'ยอดเงินที่เข้าออกจริง (฿)' }}" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" data-testid="record-amount" />

            @if ($entry_type === 'transfer')
                <div>
                    <flux:select wire:model.live="transfer_from" label="จากบัญชี" data-testid="record-transfer-from">
                        <option value="">เลือกบัญชีต้นทาง</option>
                        @foreach ($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->name }} ({{ \App\Domain\Ledger\Satang::hero($acc->balanceSatang) }})</option>
                        @endforeach
                    </flux:select>
                </div>
                <div wire:key="transfer-destination-{{ $transfer_from }}">
                    <flux:select wire:model.live="transfer_to" label="ไปบัญชี" data-testid="record-transfer-to">
                        <option value="">เลือกบัญชีปลายทาง</option>
                        @foreach ($accounts as $acc)
                            @if ((string) $acc->id !== (string) $transfer_from)
                                <option value="{{ $acc->id }}">{{ $acc->name }} ({{ \App\Domain\Ledger\Satang::hero($acc->balanceSatang) }})</option>
                            @endif
                        @endforeach
                    </flux:select>
                </div>
            @else
                <div>
                    <flux:select wire:model.live="form_account_id" label="บัญชีเงินจริง" data-testid="record-account">
                        <option value="">เลือกบัญชีเงินจริง</option>
                        @foreach ($accounts as $acc)
                            <option value="{{ $acc->id }}">{{ $acc->name }} ({{ \App\Domain\Ledger\Satang::hero($acc->balanceSatang) }})</option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            <div>
                <flux:input wire:model.live="effective_date" label="วันที่มีผล" type="date" data-testid="record-date" />
            </div>

            @if ($entry_type === 'expense')
                <div>
                    <flux:select wire:model.live="bucket_id" label="กระเป๋าจัดสรร (ไม่บังคับ)" data-testid="record-bucket">
                        <option value="">— ไม่ผูกกระเป๋า —</option>
                        @foreach ($buckets as $b)
                            <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Domain\Ledger\Satang::hero($b->balanceSatang) }})</option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            @if ($entry_type !== 'transfer')
                <div>
                    <flux:select wire:model.live="counterparty_id" label="คู่ค้า (ไม่บังคับ)" data-testid="record-counterparty">
                        <option value="">— ไม่ผูกคู่ค้า —</option>
                        @foreach ($counterparties as $cp)
                            <option value="{{ $cp->id }}">{{ $cp->name }}@if ($cp->isArchived()) (เก็บถาวร)@endif</option>
                        @endforeach
                    </flux:select>
                </div>
            @endif

            <flux:input wire:model.live.debounce.300ms="description" label="หมายเหตุ" type="text" maxlength="200" placeholder="เช่น ค่าที่ปรึกษา ลูกค้า ก" data-testid="record-description" />

            @if ($entry_type !== 'transfer')
                <div>
                    <button type="button" wire:click="$toggle('tax_open')" class="text-sm underline" aria-expanded="{{ $tax_open ? 'true' : 'false' }}" data-testid="tax-toggle">
                        {{ $tax_open ? '▾' : '▸' }} ภาษี (ไม่บังคับ)
                    </button>
                    @if ($tax_open)
                        <div class="mt-3 flex flex-col gap-3 rounded-lg border border-border-subtle p-3" data-testid="tax-section">
                            <flux:input wire:model.live.debounce.300ms="tax_base" label="ฐานก่อนภาษี (฿)" type="text" inputmode="decimal" placeholder="เว้นว่าง = ใช้ยอดเงินจริง" description="ใช้คำนวณ VAT/WHT จาก % เท่านั้น ไม่กระทบยอดเงินจริง" data-testid="record-tax-base" />
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <flux:input wire:model.live.debounce.300ms="vat" label="VAT (฿)" type="text" inputmode="decimal" placeholder="ว่าง = ไม่ระบุ" data-testid="record-vat" />
                                <flux:select wire:model.live="vat_rate" label="คำนวณ VAT จาก %" data-testid="record-vat-rate">
                                    <option value="">ไม่ใช้ %</option>
                                    @foreach (['1', '3', '5', '7', '10'] as $r)
                                        <option value="{{ $r }}">{{ $r }}%</option>
                                    @endforeach
                                </flux:select>
                            </div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <flux:input wire:model.live.debounce.300ms="wht" label="WHT (฿)" type="text" inputmode="decimal" placeholder="ว่าง = ไม่ระบุ" data-testid="record-wht" />
                                <flux:select wire:model.live="wht_rate" label="คำนวณ WHT จาก %" data-testid="record-wht-rate">
                                    <option value="">ไม่ใช้ %</option>
                                    @foreach (['1', '2', '3', '5', '10', '15'] as $r)
                                        <option value="{{ $r }}">{{ $r }}%</option>
                                    @endforeach
                                </flux:select>
                            </div>
                            <div class="text-xs text-text-secondary">ว่าง = ไม่ระบุ · 0 = ไม่มีภาษี · ภาษีเก็บแยก ไม่ถูกบวก/ลบจากยอดเงินจริงซ้ำ</div>
                            <div class="flex flex-wrap gap-3 text-xs" data-testid="record-tax-echo">
                                @foreach ($echo['tax'] as $t)
                                    <span>{{ $t['label'] }}: <span class="money">{{ $t['value'] }}</span></span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div class="flex flex-col gap-1 rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="record-echo">
                @if ($echo['lines'] === [])
                    <div class="text-text-secondary">เลือกบัญชีและกรอกยอดเพื่อดูผลต่อยอดคงเหลือ</div>
                @else
                    @foreach ($echo['lines'] as $line)
                        <div>{{ $line['label'] }}: <span class="money">{{ $line['before'] }}</span> → <span class="money">{{ $line['after'] }}</span></div>
                    @endforeach
                @endif
                @if ($echo['bucket'])
                    <div>กระเป๋า {{ $echo['bucket']['name'] }}: <span class="money">{{ $echo['bucket']['before'] }}</span> → <span class="money">{{ $echo['bucket']['after'] }}</span></div>
                @endif
                @if (isset($echo['total_before']))
                    <div class="text-xs text-text-secondary">ยอดเงินจริงรวม: <span class="money">{{ $echo['total_before'] }}</span> → <span class="money">{{ $echo['total_after'] }}</span> (โอนไม่เปลี่ยนยอดรวม)</div>
                @elseif ($entry_type !== 'transfer')
                    <div class="text-xs text-text-secondary">ภาษีไม่กระทบยอดเงินจริง</div>
                @endif
            </div>

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="$tenant->readOnly() || $recordRequest === ''" data-testid="record-submit">บันทึก</flux:button>
            </div>
            </div>
        </form>
    </flux:modal>
</div>
