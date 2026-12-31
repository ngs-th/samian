<div class="min-w-0 space-y-6 wrap-anywhere" data-testid="counterparties-surface">
    @if ($writable)
        @teleport('#page-actions')
            <div class="min-w-0"><flux:button variant="primary" icon="plus" wire:click="openCreate" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 shrink-0 self-start" data-testid="counterparty-create-btn">เพิ่มคู่ค้า</flux:button></div>
        @endteleport
    @endif
    <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]">
        <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <x-ds.field control="radio" filter wire:model.live="tab" variant="pills" label="ตัวกรองคู่ค้า" data-testid="counterparty-tabs">
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8 data-checked:underline" value="all" label="ทั้งหมด" data-testid="counterparty-tab-all" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8 data-checked:underline" value="debtor" label="ลูกหนี้" data-testid="counterparty-tab-debtor" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8 data-checked:underline" value="creditor" label="เจ้าหนี้" data-testid="counterparty-tab-creditor" />
            </x-ds.field>
            <flux:card.actions class="m-0! min-w-0 w-full flex-wrap lg:w-auto">
                <div class="w-full min-w-0 lg:w-64">
                    <x-ds.field filter type="search" wire:model.live.debounce.300ms="q" icon="magnifying-glass" placeholder="ค้นหาชื่อ เลขภาษี อีเมล เบอร์" label="ค้นหาคู่ค้า" data-testid="counterparty-search" />
                </div>
            </flux:card.actions>
            @if ($filtersActive)
                <div class="flex w-full flex-wrap items-center justify-between gap-2 text-sm text-text-secondary">
                    <span data-testid="counterparty-result-count">แสดง {{ count($items) }} จาก {{ $total }} รายการ</span>
                    <flux:button variant="ghost" wire:click="clearFilters" class="min-h-11 h-auto! whitespace-normal! lg:min-h-8" data-testid="counterparty-clear-filters">ล้างตัวกรอง</flux:button>
                </div>
            @endif
        </flux:card.header>
        <flux:card.body class="min-w-0 [--flux-bleed:var(--flux-card-px)]">
        @if ($readError !== null)
            <x-ds.empty :framed="false" title="โหลดรายการไม่สำเร็จ" data-testid="counterparties-error" button-id="counterparties-retry" state="error" />
        @elseif ($all === [])
            <x-ds.empty :framed="false" title="ยังไม่มีคู่ค้าในบัญชีนี้" description="เพิ่มลูกค้า ผู้ขาย หรือคู่ค้าเพื่อผูกกับรายการและติดตามยอดค้าง" data-testid="counterparties-empty" button-id="counterparty-empty-create" action="openCreate" button="เพิ่มคู่ค้าแรก" :read-only="! $writable" />
        @elseif ($items === [])
            <x-ds.empty :framed="false" title="ไม่พบคู่ค้าตามเงื่อนไขนี้" data-testid="counterparties-filter-empty" button-id="counterparty-filter-empty-clear" state="filtered" />
        @else
            <flux:table bleed class="w-full whitespace-normal! wrap-anywhere [&_td]:whitespace-normal! [&_th]:whitespace-normal!">
                <flux:table.columns>
                    <flux:table.column>ชื่อ</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">เขาค้างเรา</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">เราค้างเขา</flux:table.column>
                    <flux:table.column class="hidden lg:table-cell">เอกสารล่าสุด</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($items as $item)
                        <flux:table.row wire:key="cp-row-{{ $item->id }}" data-testid="cp-row-{{ $item->id }}" class="cursor-pointer">
                            <flux:table.cell variant="strong">
                                <flux:button variant="ghost" type="button" data-row-open class="justify-start! text-start! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere h-auto! px-0! lg:min-h-6 lg:min-w-0 hover:underline" wire:click="openDetail({{ $item->id }})" aria-label="ดูรายละเอียด {{ $item->name }}" data-testid="cp-name-{{ $item->id }}">{{ $item->name }}</flux:button>
                                @if ($item->isArchived())
                                    <x-ds.status inset="top bottom" data-testid="cp-archived-badge-{{ $item->id }}">เก็บถาวร</x-ds.status>
                                @endif
                                <span class="mt-0.5 block wrap-anywhere text-xs font-normal text-text-secondary">{{ $item->roleLabel() }}@if ($item->taxId) · เลขภาษี {{ $item->taxId }}@endif</span>
                                <dl class="mt-2 space-y-1 text-sm lg:hidden">
                                    <div class="flex flex-wrap justify-between gap-x-2"><dt>เขาค้างเรา</dt><dd class="min-w-0 max-w-full"><x-ds.money :satang="$balances[$item->id]['receivable'] ?? null" /></dd></div>
                                    <div class="flex flex-wrap justify-between gap-x-2"><dt>เราค้างเขา</dt><dd class="min-w-0 max-w-full"><x-ds.money :satang="$balances[$item->id]['payable'] ?? null" /></dd></div>
                                    <div class="flex flex-wrap justify-between gap-x-2"><dt>เอกสารล่าสุด</dt><dd>—</dd></div>
                                </dl>
                            </flux:table.cell>
                            <flux:table.cell class="hidden lg:table-cell" align="end"><x-ds.money :satang="$balances[$item->id]['receivable'] ?? null" data-testid="cp-owed-to-us-{{ $item->id }}" /></flux:table.cell>
                            <flux:table.cell class="hidden lg:table-cell" align="end"><x-ds.money :satang="$balances[$item->id]['payable'] ?? null" data-testid="cp-owed-by-us-{{ $item->id }}" /></flux:table.cell>
                            <flux:table.cell class="hidden lg:table-cell"><span class="text-text-secondary">—</span></flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
        </flux:card.body>
    </flux:card>

    {{-- Detail flyout (W-10): info, net position, timeline, deferred IV button --}}
    <flux:modal name="counterparty-detail" variant="flyout" position="right" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full! max-w-full! lg:max-w-md!" data-testid="cp-detail">
        @if ($detail)
            <div class="flex flex-col gap-4" data-testid="cp-detail-body">
                <div class="pe-14">
                    <flux:subheading size="sm">รายละเอียดคู่ค้า</flux:subheading>
                    <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1 wrap-anywhere">{{ $detail->name }}</flux:heading>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-text-secondary">
                        <span>{{ $detail->roleLabel() }}</span>
                        @if ($detail->isArchived())
                            <x-ds.status>เก็บถาวร</x-ds.status>
                        @endif
                    </div>
                </div>

                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                    บัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
                </div>

                <dl class="flex flex-col gap-2 text-sm lg:grid lg:grid-cols-[7.5rem_minmax(0,1fr)] lg:gap-x-3">
                    <dt class="text-text-secondary">เขาค้างเรา</dt><dd class="min-w-0 max-w-full text-end" data-testid="cp-detail-owed-to-us"><x-ds.money :satang="$balances[$detail->id]['receivable'] ?? null" /></dd>
                    <dt class="text-text-secondary">เราค้างเขา</dt><dd class="min-w-0 max-w-full text-end" data-testid="cp-detail-owed-by-us"><x-ds.money :satang="$balances[$detail->id]['payable'] ?? null" /></dd>
                    <dt class="text-text-secondary">ยอดสุทธิ</dt><dd class="min-w-0 text-end wrap-anywhere" data-testid="cp-detail-net">
                        @php $net = ($balances[$detail->id]['receivable'] ?? 0) - ($balances[$detail->id]['payable'] ?? 0); @endphp
                        {{ $net > 0 ? 'เขาค้างเรา' : ($net < 0 ? 'เราค้างเขา' : '') }} <x-ds.money :satang="abs($net)" mode="reference" /></dd>
                    <dt class="text-text-secondary">เอกสารล่าสุด</dt><dd class="text-text-secondary">—</dd>
                    @if ($detail->taxId)
                        <dt class="text-text-secondary">เลขประจำตัวผู้เสียภาษี</dt><dd class="break-all">{{ $detail->taxId }}</dd>
                    @endif
                    @if ($detail->email)
                        <dt class="text-text-secondary">อีเมล</dt><dd class="break-all">{{ $detail->email }}</dd>
                    @endif
                    @if ($detail->phone)
                        <dt class="text-text-secondary">โทรศัพท์</dt><dd class="break-all">{{ $detail->phone }}</dd>
                    @endif
                    @if ($detail->address)
                        <dt class="text-text-secondary">ที่อยู่</dt><dd class="break-words">{{ $detail->address }}</dd>
                    @endif
                    @if ($detail->notes)
                        <dt class="text-text-secondary">บันทึก</dt><dd class="break-words">{{ $detail->notes }}</dd>
                    @endif
                </dl>

                <div>
                    <flux:heading size="base" level="4">ไทม์ไลน์รายการ</flux:heading>
                    @if ($timeline === [])
                        <x-ds.empty title="ยังไม่มีรายการที่ผูกกับคู่ค้านี้" description="รายการจะแสดงเมื่อเลือกคู่ค้านี้ตอนบันทึก" data-testid="cp-timeline-empty" :framed="false" />
                    @else
                        <ol class="mt-3 flex flex-col gap-3" data-testid="cp-timeline">
                            @foreach ($timeline as $tx)
                                @php $rev = $tx->isReversed(); @endphp
                                <li class="flex flex-col gap-2 border-s-2 border-border-subtle ps-3" wire:key="cp-tl-{{ $tx->id }}" data-testid="cp-timeline-item-{{ $tx->id }}">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <x-ds.status>{{ $tx->kindLabel() }}</x-ds.status>
                                            <span class="text-xs text-text-secondary">{{ \App\Domain\Ledger\Satang::thaiDate($tx->effectiveDate) }}</span>
                                            @if ($rev)
                                                <x-ds.status>กลับรายการแล้ว</x-ds.status>
                                            @endif
                                        </div>
                                        <div class="mt-1 wrap-anywhere text-sm {{ $rev ? 'text-text-secondary line-through' : '' }}">{{ $tx->description !== '' ? $tx->description : $tx->kindLabel() }}</div>
                                        <div class="mt-0.5 wrap-anywhere text-xs text-text-secondary">{{ $tx->transferRoute() ?? $tx->accountName }}</div>
                                    </div>
                                    <x-ds.money :satang="$tx->signedSatang" :mode="$tx->kind === 'transfer' ? 'transfer' : $tx->kind" :reversed="$tx->isReversed()" />
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>

                <div class="rounded-lg border border-border-subtle p-3 text-sm">
                    <flux:button variant="outline" icon="document-plus" disabled class="border-border-control! w-full h-auto! min-h-11 whitespace-normal!" data-testid="cp-issue-invoice-btn">ออกใบแจ้งหนี้</flux:button>
                    <flux:text size="sm" class="mt-2 text-text-secondary">ออกใบแจ้งหนี้และใบเสนอราคาจากคู่ค้านี้จะรองรับในขั้นถัดไป (E05)</flux:text>
                </div>

                @error('restore')
                    <flux:callout variant="danger" data-danger icon="exclamation-triangle" data-testid="cp-restore-error">
                        <flux:text>{{ $message }}</flux:text>
                    </flux:callout>
                @enderror

                <div class="mt-2 flex flex-wrap justify-end gap-2">
                    @if ($writable && ! $detail->isArchived())
                        <flux:button variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="pencil" wire:click="openEdit({{ $detail->id }})" data-testid="cp-detail-edit-btn">แก้ไข</flux:button>
                        <flux:button variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="archive-box" wire:click="openArchive({{ $detail->id }})" data-testid="cp-detail-archive-btn">เก็บถาวร</flux:button>
                    @elseif ($writable && $detail->isArchived())
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" icon="arrow-uturn-left" wire:click="restore({{ $detail->id }})" data-testid="cp-detail-restore-btn">กู้คืน</flux:button>
                    @endif
                    <flux:modal.close>
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="ghost" type="button" wire:click="closeDetail" data-testid="cp-detail-close-btn">ปิด</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @else
            <div class="flex flex-col gap-3">
                <flux:text>ไม่พบคู่ค้านี้ในบัญชีของคุณ</flux:text>
                <flux:modal.close>
                    <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="ghost" type="button" wire:click="closeDetail">ปิด</flux:button>
                </flux:modal.close>
            </div>
        @endif
    </flux:modal>

    {{-- Create / edit modal --}}
    <x-ds.confirm name="counterparty-form" :tenant="$tenant" method="submitForm" :title="$editingId !== null ? 'แก้ไขคู่ค้า' : 'เพิ่มคู่ค้า'" :blocked="! $writable" button-id="cp-submit-btn" error-key="form" error-id="cp-form-error-callout">
        <x-ds.field wire:model.live.debounce.300ms="name" label="ชื่อคู่ค้า" type="text" maxlength="80" placeholder="เช่น ลูกค้า ข หรือ ร้าน ง" data-testid="cp-name-input" />

        <x-ds.field control="select" wire:model.live="role_hint" label="ประเภท (ไม่บังคับ)" data-testid="cp-role-select">
            @foreach (\App\Domain\Ledger\Counterparty::ROLE_LABELS as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ds.field>

        <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
            <x-ds.field wire:model.live.debounce.300ms="tax_id" label="เลขประจำตัวผู้เสียภาษี (ไม่บังคับ)" type="text" maxlength="30" placeholder="13 หลัก" data-testid="cp-tax-input" />
            <x-ds.field wire:model.live.debounce.300ms="phone" label="โทรศัพท์ (ไม่บังคับ)" type="text" maxlength="40" placeholder="08x-xxx-xxxx" data-testid="cp-phone-input" />
        </div>
        <x-ds.field wire:model.live.debounce.300ms="email" label="อีเมล (ไม่บังคับ)" type="text" maxlength="120" placeholder="name@example.com" data-testid="cp-email-input" />
        <x-ds.field wire:model.live.debounce.300ms="address" label="ที่อยู่ (ไม่บังคับ)" type="text" maxlength="300" data-testid="cp-address-input" />
        <x-ds.field control="textarea" wire:model.live.debounce.300ms="notes" label="บันทึก (ไม่บังคับ)" type="text" maxlength="500" data-testid="cp-notes-input" />
    </x-ds.confirm>

    {{-- Archive confirm modal --}}
    <x-ds.confirm name="counterparty-archive" :tenant="$tenant" method="submitArchive" title="เก็บคู่ค้าเข้าคลัง" :blocked="! $writable" danger button="ยืนยันเก็บถาวร" button-id="cp-archive-submit-btn" error-key="archive">
        <div class="text-sm">
            <div class="font-medium">{{ $archiveName }}</div>
            <div class="mt-1 text-text-secondary">เก็บถาวรแล้วจะเลือกผูกกับรายการใหม่ไม่ได้ แต่รายการเก่ายังแสดงชื่อเดิมและกู้คืนได้</div>
        </div>
    </x-ds.confirm>
</div>
