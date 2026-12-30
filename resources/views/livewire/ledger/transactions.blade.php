<div data-testid="transactions-surface" x-data
     x-init="const entry = new URLSearchParams(location.search).get('entry'); if (/^[1-9][0-9]{0,14}$/.test(entry)) $wire.openDetail(Number(entry))"
     x-on:record-open.window="if ($wire.writable && window.moneyWrites?.canOpen()) { $wire.openRecord('income'); }">
    {{-- Filters (W-04) --}}
    <div class="mb-4 flex flex-col gap-3">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ds.field filter type="search" wire:model.live.debounce.300ms="q" placeholder="ค้นหารายการ คู่ค้า…" icon="magnifying-glass" label="ค้นหารายการ" data-testid="filter-q" />
            <x-ds.field filter wire:model.live="from" type="date" label="วันที่เริ่มต้น" data-testid="filter-from" />
            <x-ds.field filter wire:model.live="to" type="date" label="วันที่สิ้นสุด" data-testid="filter-to" />
            <x-ds.field filter control="select" wire:model.live="account_id" label="กรองตามบัญชี" data-testid="filter-account">
                <option value="">ทุกบัญชี</option>
                @foreach ($allAccounts as $acc)
                    <option value="{{ $acc->id }}">{{ $acc->name }}@if ($acc->isClosed()) (ปิดแล้ว)@endif</option>
                @endforeach
            </x-ds.field>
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
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
            <span role="status" class="text-sm text-text-secondary">กำลังโหลดรายการ…</span>
            <flux:skeleton.group animate="pulse" class="flex flex-col gap-3">
                <flux:skeleton.line class="w-1/3" />
                <flux:skeleton.line class="w-2/3" />
                <flux:skeleton.line class="w-1/2" />
            </flux:skeleton.group>
        </flux:card>
    </div>

    <div wire:loading.remove.delay.short>
        @if ($readError !== null)
            <x-ds.empty title="โหลดรายการไม่สำเร็จ" data-testid="transactions-error" state="error" />
        @elseif ($result['items'] === [] && $result['total'] === 0 && $filtersActive)
            <x-ds.empty title="ไม่พบรายการตามเงื่อนไขนี้" data-testid="filter-empty" state="filtered" />
        @elseif ($result['items'] === [])
            <x-ds.empty title="ยังไม่มีรายการ" description="บันทึกรายรับหรือรายจ่ายเพื่อเริ่มติดตามยอดเงิน" data-testid="transactions-empty" action="openRecord('income')" button="บันทึกรายการแรก" :read-only="! $writable" />
        @else
            {{-- Desktop table (md and up) --}}
            <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere hidden lg:block dark:bg-surface-raised!">
                <flux:table class="w-full" style="table-layout: fixed">
                    <flux:table.columns>
                        <flux:table.column class="w-[7.5rem]">วันที่</flux:table.column>
                        <flux:table.column>รายการ</flux:table.column>
                        <flux:table.column class="w-[10rem]">บัญชี</flux:table.column>
                        <flux:table.column align="end" class="w-[10.5rem]">ยอด</flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($result['items'] as $tx)
                            @php $isRev = $tx->isReversed(); @endphp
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
                                        <x-ds.money :satang="$tx->signedSatang" :mode="$tx->kind === 'transfer' ? ($account_id !== '' ? 'leg' : 'transfer') : $tx->kind" :reversed="$tx->isReversed()" data-testid="tx-amount-{{ $tx->id }}" />
                                        @if ($tx->isReversed())
                                            <x-ds.status data-testid="tx-reversed-tag-{{ $tx->id }}">กลับรายการแล้ว</x-ds.status>
                                        @endif
                                        @if ($tx->hasTax())
                                            <span class="mt-0.5 max-w-full text-end text-xs text-text-secondary" data-testid="tx-tax-{{ $tx->id }}">VAT <x-ds.money :satang="$tx->vatSatang" mode="vat" /> · WHT <x-ds.money :satang="$tx->whtSatang" mode="wht" /></span>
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
                    @php $isRev = $tx->isReversed(); @endphp
                    <button type="button" wire:key="tx-mobile-{{ $tx->id }}" data-testid="tx-mobile-{{ $tx->id }}" wire:click="openDetail({{ $tx->id }})"
                        class="flex w-full flex-wrap items-start justify-between gap-3 rounded-xl border border-border-subtle bg-surface-raised p-3 text-start">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium {{ $isRev ? 'line-through text-text-secondary' : '' }}">{{ $tx->description !== '' ? $tx->description : $tx->kindLabel() }}</div>
                            <div class="mt-0.5 text-xs text-text-secondary">{{ \App\Domain\Ledger\Satang::thaiDate($tx->effectiveDate) }} · {{ $tx->kindLabel() }} · {{ $tx->transferRoute() ?? $tx->accountName }}@if ($tx->counterpartyName) · {{ $tx->counterpartyName }}@endif</div>
                            @if ($tx->isReversed())
                                <x-ds.status>กลับรายการแล้ว</x-ds.status>
                            @endif
                        </div>
                        <div class="flex min-w-0 max-w-full flex-col items-end">
                            <x-ds.money :satang="$tx->signedSatang" :mode="$tx->kind === 'transfer' ? ($account_id !== '' ? 'leg' : 'transfer') : $tx->kind" :reversed="$tx->isReversed()" />
                            @if ($tx->hasTax())
                                <span class="mt-0.5 max-w-full text-end text-xs text-text-secondary">VAT <x-ds.money :satang="$tx->vatSatang" mode="vat" /> · WHT <x-ds.money :satang="$tx->whtSatang" mode="wht" /></span>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>

            @if ($result['lastPage'] > 1)
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm">
                    <span class="text-text-secondary">หน้า {{ $result['page'] }} จาก {{ $result['lastPage'] }}</span>
                    <div class="flex gap-2">
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" size="sm" variant="ghost" icon="chevron-left" :disabled="$result['page'] <= 1" wire:click="goToPage({{ $result['page'] - 1 }})">ก่อนหน้า</flux:button>
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" size="sm" variant="ghost" icon-trailing="chevron-right" :disabled="$result['page'] >= $result['lastPage']" wire:click="goToPage({{ $result['page'] + 1 }})">ถัดไป</flux:button>
                    </div>
                </div>
            @endif
        @endif
    </div>

    {{-- Detail flyout (W-04): full record + origin + กลับรายการ only --}}
    <flux:modal name="tx-detail" variant="flyout" position="right" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full! max-w-full! lg:max-w-md!" data-testid="tx-detail">
        <x-write-outcome />
        @if ($detail)
            @php $d = $detail['transaction']; $sib = $detail['sibling']; @endphp
            <div class="flex flex-col gap-4" data-testid="tx-detail-body">
                <div class="pe-14">
                    <flux:subheading size="sm">รายละเอียดรายการ #{{ $d->id }}</flux:subheading>
                    <flux:heading size="lg" level="3" tabindex="-1" autofocus class="mt-1 wrap-anywhere">{{ $d->description !== '' ? $d->description : $d->kindLabel() }}</flux:heading>
                </div>

                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                    บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
                </div>

                <dl class="grid grid-cols-1 lg:grid-cols-[7rem_minmax(0,1fr)] [&_dd]:min-w-0 wrap-anywhere gap-x-3 gap-y-2 text-sm">
                    <dt class="text-text-secondary">ชนิด</dt><dd>{{ $d->kindLabel() }}@if ($d->isReversed()) · <x-ds.status>กลับรายการแล้ว</x-ds.status>@endif</dd>
                    <dt class="text-text-secondary">บัญชี</dt><dd>{{ $d->transferRoute() ?? $d->accountName }}</dd>
                    @if ($d->counterpartyName)
                        <dt class="text-text-secondary">คู่ค้า</dt><dd data-testid="tx-detail-counterparty">{{ $d->counterpartyName }}</dd>
                    @endif
                    <dt class="text-text-secondary">ยอด</dt><dd class="text-end"><x-ds.money :satang="$d->signedSatang" :mode="$d->kind === 'transfer' ? ($account_id !== '' ? 'leg' : 'transfer') : $d->kind" :reversed="$d->isReversed()" /></dd>
                    <dt class="text-text-secondary">วันที่มีผล</dt><dd>{{ \App\Domain\Ledger\Satang::thaiDate($d->effectiveDate) }}</dd>
                    @if ($d->bucketName)
                        <dt class="text-text-secondary">กระเป๋าจัดสรร</dt><dd>{{ $d->bucketName }}</dd>
                    @endif
                    @if ($d->kind !== 'transfer')
                        <dt class="text-text-secondary">VAT</dt><dd class="text-end"><x-ds.money :satang="$d->vatSatang" mode="vat" /></dd>
                        <dt class="text-text-secondary">WHT</dt><dd class="text-end"><x-ds.money :satang="$d->whtSatang" mode="wht" /></dd>
                    @endif
                    <dt class="text-text-secondary">ที่มา</dt><dd>{{ $d->source === 'pending_settlement' ? 'ชำระรายการค้าง' : 'มือ (manual)' }}</dd>
                    @if ($d->reversesId !== null)
                        <dt class="text-text-secondary">กลับรายการของ</dt><dd>รายการ #{{ $d->reversesId }}@if ($detail['reverses']) · {{ $detail['reverses']->description }}@endif</dd>
                    @endif
                    @if ($detail['reversedBy'])
                        <dt class="text-text-secondary">ถูกกลับโดย</dt><dd>รายการ #{{ $detail['reversedBy']->id }}</dd>
                    @endif
                    @if ($sib)
                        <dt class="text-text-secondary">ขาอีกด้าน</dt><dd>#{{ $sib->id }} · {{ $sib->accountName }} <x-ds.money :satang="$sib->signedSatang" mode="leg" /></dd>
                    @endif
                    @if ($d->taxEventId)
                        <dt class="text-text-secondary">รหัสเหตุการณ์ภาษี</dt><dd class="break-all text-xs">{{ $d->taxEventId }}</dd>
                    @endif
                </dl>

                <div class="mt-2 flex flex-wrap justify-end gap-2">
                    @if ($writable && ! $d->isReversed() && $d->kind !== 'reversal')
                        <flux:button variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="arrow-uturn-left" wire:click="openReverse({{ $d->id }})" data-testid="detail-reverse-btn">กลับรายการ</flux:button>
                    @endif
                    @if ($writable && $d->isReversed() && $d->source === 'pending_settlement')
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" :href="route('tenant.pending', ['tenant' => $tenant->id, 'direction' => $d->kind === 'income' ? 'receivable' : 'payable'])">ไปที่รายการค้าง</flux:button>
                    @elseif ($writable && $d->isReversed())
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" icon="plus" wire:click="recordAgain({{ $d->id }})" data-testid="detail-record-again-btn">บันทึกใหม่จากรายการนี้</flux:button>
                    @endif
                    <flux:modal.close>
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="ghost" type="button">ปิด</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @else
            <div class="flex flex-col gap-3">
                <flux:text>ไม่พบรายการนี้ในบัญชีของคุณ</flux:text>
                <flux:modal.close>
                    <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="ghost" type="button">ปิด</flux:button>
                </flux:modal.close>
            </div>
        @endif
    </flux:modal>

    {{-- Reverse confirm modal --}}
    <x-ds.confirm name="tx-reverse" :tenant="$tenant" method="submitReverse" title="กลับรายการ" :request-id="$reverseRequest" danger button="ยืนยันกลับรายการ" error-key="reversal">
        @if ($reversing)
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="reverse-echo">
                <div>{{ $reversing->kindLabel() }} · {{ $reversing->description !== '' ? $reversing->description : $reversing->kindLabel() }}</div>
                <div class="mt-1">{{ $reversing->accountName }}@if ($reversing->counterpartAccountName) ↔ {{ $reversing->counterpartAccountName }}@endif</div>
                <div class="mt-1">ยอดเดิม <x-ds.money :satang="$reversing->signedSatang" mode="reference" /> → สร้างรายการกลับที่ผูกกับ #{{ $reversing->id }} (รายการเดิมไม่ถูกลบ)</div>
            </div>
            @if ($pendingPreview)
                <div class="wrap-anywhere text-sm" data-testid="pending-reversal-preview">
                    @if ($pendingPreview['item']->status === 'cancelled')
                        รายการค้างที่ยกเลิกแล้วจะไม่กลับมาเป็นยอดค้าง
                    @else
                        คงค้างของ {{ $pendingPreview['item']->counterpartyName }} จะกลับเป็น <x-ds.money :satang="$pendingPreview['remaining']" mode="reference" />
                    @endif
                    @if ($reversing->whtSatang)
                        <div>ภาษีหัก ณ ที่จ่าย <x-ds.money :satang="$reversing->whtSatang" mode="wht" /> ถูกกลับด้วย</div>
                    @endif
                    @if ($reversing->vatSatang !== null)
                        <div>VAT <x-ds.money :satang="$reversing->vatSatang" mode="vat" /> ถูกกลับด้วย</div>
                    @endif
                </div>
            @endif
            <x-ds.field wire:model.live="reversal_date" label="วันที่มีผลของรายการกลับ" type="date" />
        @endif
    </x-ds.confirm>

    {{-- W-05 record form --}}
    <x-ds.confirm name="record-entry" :tenant="$tenant" method="submitRecord" title="บันทึกรายการ" :request-id="$recordRequest" button="บันทึก" button-id="record-submit" error-key="record" echo-id="record-echo-tenant" error-id="record-error-callout">
        <x-ds.field control="radio" wire:model.live="entry_type" variant="pills" label="ชนิดรายการ" data-testid="entry-type">
            <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="income" label="รับ" />
            <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="expense" label="จ่าย" />
            <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="transfer" label="โอน" />
        </x-ds.field>

        <x-ds.field wire:model.live.debounce.300ms="amount" :label="$entry_type === 'transfer' ? 'ยอดโอน (฿)' : 'ยอดเงินที่เข้าออกจริง (฿)'" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" data-testid="record-amount" />

        @if ($entry_type === 'transfer')
            <div>
                <x-ds.field control="select" wire:model.live="transfer_from" label="จากบัญชี" data-testid="record-transfer-from">
                    <option value="">เลือกบัญชีต้นทาง</option>
                    @foreach ($accounts as $acc)
                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ \App\Domain\Ledger\Satang::hero($acc->balanceSatang) }})</option>
                    @endforeach
                </x-ds.field>
            </div>
            <div wire:key="transfer-destination-{{ $transfer_from }}">
                <x-ds.field control="select" wire:model.live="transfer_to" label="ไปบัญชี" data-testid="record-transfer-to">
                    <option value="">เลือกบัญชีปลายทาง</option>
                    @foreach ($accounts as $acc)
                        @if ((string) $acc->id !== (string) $transfer_from)
                            <option value="{{ $acc->id }}">{{ $acc->name }} ({{ \App\Domain\Ledger\Satang::hero($acc->balanceSatang) }})</option>
                        @endif
                    @endforeach
                </x-ds.field>
            </div>
        @else
            <div>
                <x-ds.field control="select" wire:model.live="form_account_id" label="บัญชีเงินจริง" data-testid="record-account">
                    <option value="">เลือกบัญชีเงินจริง</option>
                    @foreach ($accounts as $acc)
                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ \App\Domain\Ledger\Satang::hero($acc->balanceSatang) }})</option>
                    @endforeach
                </x-ds.field>
            </div>
        @endif

        <div>
            <x-ds.field wire:model.live="effective_date" label="วันที่มีผล" type="date" data-testid="record-date" />
        </div>

        @if ($entry_type === 'expense')
            <div>
                <x-ds.field control="select" wire:model.live="bucket_id" label="กระเป๋าจัดสรร (ไม่บังคับ)" data-testid="record-bucket">
                    <option value="">— ไม่ผูกกระเป๋า —</option>
                    @foreach ($buckets as $b)
                        <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Domain\Ledger\Satang::hero($b->balanceSatang) }})</option>
                    @endforeach
                </x-ds.field>
            </div>
        @endif

        @if ($entry_type !== 'transfer')
            <div>
                <x-ds.field control="select" wire:model.live="counterparty_id" label="คู่ค้า (ไม่บังคับ)" data-testid="record-counterparty">
                    <option value="">— ไม่ผูกคู่ค้า —</option>
                    @foreach ($counterparties as $cp)
                        <option value="{{ $cp->id }}">{{ $cp->name }}@if ($cp->isArchived()) (เก็บถาวร)@endif</option>
                    @endforeach
                </x-ds.field>
            </div>
        @endif

        <x-ds.field optional wire:model.live.debounce.300ms="description" label="หมายเหตุ" type="text" maxlength="200" placeholder="เช่น ค่าที่ปรึกษา ลูกค้า ก" data-testid="record-description" />

        @if ($entry_type !== 'transfer')
            <div>
                <flux:button type="button" variant="ghost" wire:click="$toggle('tax_open')" class="h-auto! min-h-11 max-w-full whitespace-normal! text-sm underline" aria-expanded="{{ $tax_open ? 'true' : 'false' }}" data-testid="tax-toggle">
                    {{ $tax_open ? '▾' : '▸' }} ภาษี (ไม่บังคับ)
                </flux:button>
                @if ($tax_open)
                    <div class="mt-3 flex flex-col gap-3 rounded-lg border border-border-subtle p-3" data-testid="tax-section">
                        <x-ds.field optional wire:model.live.debounce.300ms="tax_base" label="ฐานก่อนภาษี (฿)" type="text" inputmode="decimal" description="เว้นว่างเพื่อใช้ยอดเงินจริง · ใช้คำนวณ VAT/WHT จาก % เท่านั้น ไม่กระทบยอดเงินจริง" data-testid="record-tax-base" />
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-ds.field optional wire:model.live.debounce.300ms="vat" label="VAT (฿)" type="text" inputmode="decimal" description="ว่าง = ไม่ระบุ" data-testid="record-vat" />
                            <x-ds.field optional control="select" wire:model.live="vat_rate" label="คำนวณ VAT จาก %" data-testid="record-vat-rate">
                                <option value="">ไม่ใช้ %</option>
                                @foreach (['1', '3', '5', '7', '10'] as $r)
                                    <option value="{{ $r }}">{{ $r }}%</option>
                                @endforeach
                            </x-ds.field>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-ds.field optional wire:model.live.debounce.300ms="wht" label="WHT (฿)" type="text" inputmode="decimal" description="ว่าง = ไม่ระบุ" data-testid="record-wht" />
                            <x-ds.field optional control="select" wire:model.live="wht_rate" label="คำนวณ WHT จาก %" data-testid="record-wht-rate">
                                <option value="">ไม่ใช้ %</option>
                                @foreach (['1', '2', '3', '5', '10', '15'] as $r)
                                    <option value="{{ $r }}">{{ $r }}%</option>
                                @endforeach
                            </x-ds.field>
                        </div>
                        <div class="text-xs text-text-secondary">ว่าง = ไม่ระบุ · 0 = ไม่มีภาษี · ภาษีเก็บแยก ไม่ถูกบวก/ลบจากยอดเงินจริงซ้ำ</div>
                        <div class="flex flex-wrap gap-3 text-xs" data-testid="record-tax-echo">
                            @foreach ($echo['tax'] as $t)
                                <span>{{ $t['label'] }}: <x-ds.money :satang="$t['value']" :mode="strtolower($t['label'])" /></span>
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
                    <div>{{ $line['label'] }}: <x-ds.money :satang="$line['before']" mode="reference" /> → <x-ds.money :satang="$line['after']" mode="reference" /></div>
                @endforeach
            @endif
            @if ($echo['bucket'])
                <div>กระเป๋า {{ $echo['bucket']['name'] }}: <x-ds.money :satang="$echo['bucket']['before']" mode="reference" /> → <x-ds.money :satang="$echo['bucket']['after']" mode="reference" /></div>
            @endif
            @if (isset($echo['total_before']))
                <div class="text-xs text-text-secondary">ยอดเงินจริงรวม: <x-ds.money :satang="$echo['total_before']" mode="reference" /> → <x-ds.money :satang="$echo['total_after']" mode="reference" /> (โอนไม่เปลี่ยนยอดรวม)</div>
            @elseif ($entry_type !== 'transfer')
                <div class="text-xs text-text-secondary">ภาษีไม่กระทบยอดเงินจริง</div>
            @endif
        </div>
    </x-ds.confirm>
</div>
