<div class="flex flex-col gap-5 wrap-anywhere [&_button]:min-h-11 [&_button]:min-w-11 [&_input]:min-h-11 [&_select]:min-h-11 [&_[data-flux-button]]:max-w-full [&_[data-flux-button]]:whitespace-normal!" data-testid="counterparties-surface">
    <div class="flex flex-col gap-3">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <flux:text size="sm" class="text-text-secondary">ลูกค้า ผู้ขาย และคู่ค้าทั้งหมดของบัญชี {{ $tenant->badgeLabel() }}</flux:text>
            </div>
            @if ($writable)
                <flux:button variant="primary" icon="plus" wire:click="openCreate" class="shrink-0 self-start" data-testid="counterparty-create-btn">เพิ่ม</flux:button>
            @endif
        </div>

        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:radio.group wire:model.live="tab" variant="pills" label="ตัวกรองคู่ค้า" data-testid="counterparty-tabs" data-wrap-group>
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="all" label="ทั้งหมด" data-testid="counterparty-tab-all" />
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="debtor" label="ลูกหนี้" data-testid="counterparty-tab-debtor" />
                <flux:radio class="min-h-11 max-w-full whitespace-normal! data-checked:underline" value="creditor" label="เจ้าหนี้" data-testid="counterparty-tab-creditor" />
            </flux:radio.group>
            <div class="w-full sm:max-w-xs">
                <flux:input wire:model.live.debounce.300ms="q" icon="magnifying-glass" placeholder="ค้นหาชื่อ เลขภาษี อีเมล เบอร์" aria-label="ค้นหาคู่ค้า" data-testid="counterparty-search" />
            </div>
        </div>

        @if ($filtersActive)
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-text-secondary">
                <span data-testid="counterparty-result-count">แสดง {{ count($items) }} จาก {{ $total }} รายการ</span>
                <button type="button" wire:click="clearFilters" class="underline" data-testid="counterparty-clear-filters">ล้างตัวกรอง</button>
            </div>
        @endif
    </div>

    @if ($readError !== null)
        <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="โหลดรายการไม่สำเร็จ" data-testid="counterparties-error">
            <flux:text>{{ $readError }}</flux:text>
            <flux:button variant="ghost" size="sm" wire:click="$refresh" class="mt-2" data-testid="counterparties-retry">ลองอีกครั้ง</flux:button>
        </flux:callout>
    @elseif ($all === [])
        <flux:card class="dark:bg-surface-raised!" data-testid="counterparties-empty">
            <div class="flex flex-col gap-1">
                <flux:text>ยังไม่มีคู่ค้าในบัญชีนี้</flux:text>
                @if ($writable)
                    <flux:subheading size="sm" class="text-text-secondary">เพิ่มลูกค้า ผู้ขาย หรือคู่ค้าเพื่อผูกกับรายการและติดตามยอดค้าง</flux:subheading>
                    <div class="mt-3">
                        <flux:button variant="primary" icon="plus" wire:click="openCreate" data-testid="counterparty-empty-create">เพิ่มคู่ค้าแรก</flux:button>
                    </div>
                @endif
            </div>
        </flux:card>
    @elseif ($items === [])
        <flux:card class="dark:bg-surface-raised!" data-testid="counterparties-filter-empty">
            <flux:text>ไม่พบคู่ค้าตามเงื่อนไขนี้</flux:text>
            <div class="mt-3">
                <flux:button variant="outline" size="sm" wire:click="clearFilters" data-testid="counterparty-filter-empty-clear">ล้างตัวกรอง</flux:button>
            </div>
        </flux:card>
    @else
        {{-- Desktop table (lg and up) --}}
        <flux:card class="hidden lg:block dark:bg-surface-raised!">
            <flux:table class="w-full whitespace-normal! wrap-anywhere">
                <flux:table.columns>
                    <flux:table.column>ชื่อ</flux:table.column>
                    <flux:table.column align="end" class="w-1/5">เขาค้างเรา</flux:table.column>
                    <flux:table.column align="end" class="w-1/5">เราค้างเขา</flux:table.column>
                    <flux:table.column class="w-1/6">เอกสารล่าสุด</flux:table.column>
                    <flux:table.column align="end" class="w-1/12"><span class="sr-only">จัดการ</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($items as $item)
                        <flux:table.row wire:key="cp-row-{{ $item->id }}" data-testid="cp-row-{{ $item->id }}" class="cursor-pointer" wire:click="openDetail({{ $item->id }})">
                            <flux:table.cell variant="strong" class="max-w-0">
                                <span class="flex min-w-0 max-w-full items-baseline gap-1.5">
                                    <span class="min-w-0 truncate {{ $item->isArchived() ? 'font-normal text-text-secondary' : '' }}" data-testid="cp-name-{{ $item->id }}">{{ $item->name }}</span>
                                    @if ($item->isArchived())
                                        <flux:badge size="sm" color="zinc" variant="outline" class="shrink-0 border border-current! bg-transparent! text-text-secondary!" data-testid="cp-archived-badge-{{ $item->id }}">เก็บถาวร</flux:badge>
                                    @endif
                                </span>
                                <span class="mt-0.5 block truncate text-xs font-normal text-text-secondary">{{ $item->roleLabel() }}@if ($item->taxId) · เลขภาษี {{ $item->taxId }}@endif</span>
                            </flux:table.cell>
                            <flux:table.cell align="end"><span class="money whitespace-normal! wrap-anywhere text-text-secondary" data-testid="cp-owed-to-us-{{ $item->id }}">{{ isset($balances[$item->id]['receivable']) ? $satang::hero($balances[$item->id]['receivable']) : '—' }}</span></flux:table.cell>
                            <flux:table.cell align="end"><span class="money whitespace-normal! wrap-anywhere text-text-secondary" data-testid="cp-owed-by-us-{{ $item->id }}">{{ isset($balances[$item->id]['payable']) ? $satang::hero($balances[$item->id]['payable']) : '—' }}</span></flux:table.cell>
                            <flux:table.cell><span class="text-text-secondary">—</span></flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="ghost" icon="chevron-right" square wire:click.stop="openDetail({{ $item->id }})" aria-label="ดูรายละเอียด {{ $item->name }}" data-testid="cp-open-{{ $item->id }}" />
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>

        {{-- Mobile / tablet cards (< lg) --}}
        <div class="flex flex-col gap-3 lg:hidden">
            @foreach ($items as $item)
                <button type="button" wire:key="cp-card-{{ $item->id }}" wire:click="openDetail({{ $item->id }})" data-testid="cp-card-{{ $item->id }}"
                    class="flex w-full flex-col gap-2 rounded-xl border border-border-subtle bg-surface-raised p-3 text-start">
                    <span class="flex w-full flex-wrap items-start justify-between gap-3">
                        <span class="min-w-0 w-full">
                            <span class="block wrap-anywhere text-sm font-medium {{ $item->isArchived() ? 'text-text-secondary' : '' }}" data-testid="cp-name-mobile-{{ $item->id }}">{{ $item->name }}</span>
                            @if ($item->taxId)
                                <span class="mt-0.5 block truncate text-xs text-text-secondary">เลขภาษี {{ $item->taxId }}</span>
                            @endif
                        </span>
                        <span class="shrink-0">
                            @if ($item->isArchived())
                                <flux:badge size="sm" color="zinc" variant="outline" class="border border-current! bg-transparent! text-text-secondary!">เก็บถาวร</flux:badge>
                            @else
                                <flux:badge size="sm" color="zinc" variant="outline" class="text-text-primary!">{{ $item->roleLabel() }}</flux:badge>
                            @endif
                        </span>
                    </span>
                    <span class="flex w-full flex-col gap-1 text-xs text-text-secondary">
                        <span class="flex flex-wrap items-baseline justify-between gap-x-2">เขาค้างเรา <span class="money min-w-0 max-w-full text-end whitespace-normal! wrap-anywhere text-sm text-text-primary" data-testid="cp-owed-to-us-mobile-{{ $item->id }}">{{ isset($balances[$item->id]['receivable']) ? $satang::hero($balances[$item->id]['receivable']) : '—' }}</span></span>
                        <span class="flex flex-wrap items-baseline justify-between gap-x-2">เราค้างเขา <span class="money min-w-0 max-w-full text-end whitespace-normal! wrap-anywhere text-sm text-text-primary" data-testid="cp-owed-by-us-mobile-{{ $item->id }}">{{ isset($balances[$item->id]['payable']) ? $satang::hero($balances[$item->id]['payable']) : '—' }}</span></span>
                        <span class="block">เอกสารล่าสุด <span class="block text-sm text-text-primary" data-testid="cp-latest-doc-mobile-{{ $item->id }}">—</span></span>
                    </span>
                </button>
            @endforeach
        </div>
    @endif

    {{-- Detail flyout (W-10): info, net position, timeline, deferred IV button --}}
    <flux:modal name="counterparty-detail" variant="flyout" position="right" class="w-full max-w-full! lg:max-w-md! p-4! wrap-anywhere dark:bg-surface-raised! dark:border-s-border-subtle!" data-testid="cp-detail">
        @if ($detail)
            <div class="flex flex-col gap-4" data-testid="cp-detail-body">
                <div class="pe-12">
                    <flux:subheading size="sm">รายละเอียดคู่ค้า</flux:subheading>
                    <flux:heading tabindex="-1" autofocus size="lg" level="3" class="mt-1 wrap-anywhere">{{ $detail->name }}</flux:heading>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-text-secondary">
                        <span>{{ $detail->roleLabel() }}</span>
                        @if ($detail->isArchived())
                            <flux:badge size="sm" color="zinc" variant="outline" class="border border-current! bg-transparent! text-text-secondary!">เก็บถาวร</flux:badge>
                        @endif
                    </div>
                </div>

                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                    บัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
                </div>

                <dl class="flex flex-col gap-2 text-sm lg:grid lg:grid-cols-[7.5rem_minmax(0,1fr)] lg:gap-x-3">
                    <dt class="text-text-secondary">เขาค้างเรา</dt><dd class="money min-w-0 max-w-full text-end whitespace-normal! wrap-anywhere text-text-secondary" data-testid="cp-detail-owed-to-us">{{ isset($balances[$detail->id]['receivable']) ? $satang::hero($balances[$detail->id]['receivable']) : '—' }}</dd>
                    <dt class="text-text-secondary">เราค้างเขา</dt><dd class="money min-w-0 max-w-full text-end whitespace-normal! wrap-anywhere text-text-secondary" data-testid="cp-detail-owed-by-us">{{ isset($balances[$detail->id]['payable']) ? $satang::hero($balances[$detail->id]['payable']) : '—' }}</dd>
                    <dt class="text-text-secondary">ยอดสุทธิ</dt><dd class="min-w-0 text-end wrap-anywhere" data-testid="cp-detail-net">
                        @php $net = ($balances[$detail->id]['receivable'] ?? 0) - ($balances[$detail->id]['payable'] ?? 0); @endphp
                        {{ $net > 0 ? 'เขาค้างเรา' : ($net < 0 ? 'เราค้างเขา' : '') }} <span class="money">{{ $satang::hero(abs($net)) }}</span></dd>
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
                        <flux:text size="sm" class="mt-2 text-text-secondary" data-testid="cp-timeline-empty">ยังไม่มีรายการที่ผูกกับคู่ค้านี้</flux:text>
                    @else
                        <ol class="mt-3 flex flex-col gap-3" data-testid="cp-timeline">
                            @foreach ($timeline as $tx)
                                @php $neg = $tx->signedSatang < 0; $rev = $tx->isReversed(); @endphp
                                <li class="flex flex-col gap-2 border-s-2 border-border-subtle ps-3" wire:key="cp-tl-{{ $tx->id }}" data-testid="cp-timeline-item-{{ $tx->id }}">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <flux:badge size="sm" color="zinc" variant="outline" class="text-text-primary!">{{ $tx->kindLabel() }}</flux:badge>
                                            <span class="text-xs text-text-secondary">{{ \App\Domain\Ledger\Satang::thaiDate($tx->effectiveDate) }}</span>
                                            @if ($rev)
                                                <span class="text-xs text-text-secondary">· กลับรายการแล้ว</span>
                                            @endif
                                        </div>
                                        <div class="mt-1 wrap-anywhere text-sm {{ $rev ? 'text-text-secondary line-through' : '' }}">{{ $tx->description !== '' ? $tx->description : $tx->kindLabel() }}</div>
                                        <div class="mt-0.5 wrap-anywhere text-xs text-text-secondary">{{ $tx->transferRoute() ?? $tx->accountName }}</div>
                                    </div>
                                    <span class="money min-w-0 max-w-full text-end wrap-anywhere text-sm {{ $rev ? 'line-through text-text-secondary' : ($neg ? 'text-negative' : 'text-positive') }}" aria-hidden="true">{{ $satang::signed($tx->signedSatang) }}</span><span class="sr-only">{{ $satang::aria($tx->signedSatang) }}</span>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>

                <div class="rounded-lg border border-border-subtle p-3 text-sm">
                    <flux:button variant="outline" icon="document-plus" disabled class="w-full h-auto! min-h-11 whitespace-normal!" data-testid="cp-issue-invoice-btn">ออกใบแจ้งหนี้</flux:button>
                    <flux:text size="sm" class="mt-2 text-text-secondary">ออกใบแจ้งหนี้และใบเสนอราคาจากคู่ค้านี้จะรองรับในขั้นถัดไป (E05)</flux:text>
                </div>

                @error('restore')
                    <flux:callout variant="danger" data-danger icon="exclamation-triangle" data-testid="cp-restore-error">
                        <flux:text>{{ $message }}</flux:text>
                    </flux:callout>
                @enderror

                <div class="mt-2 flex flex-wrap justify-end gap-2">
                    @if ($writable && ! $detail->isArchived())
                        <flux:button variant="outline" icon="pencil" wire:click="openEdit({{ $detail->id }})" data-testid="cp-detail-edit-btn">แก้ไข</flux:button>
                        <flux:button variant="outline" icon="archive-box" wire:click="openArchive({{ $detail->id }})" data-testid="cp-detail-archive-btn">เก็บถาวร</flux:button>
                    @elseif ($writable && $detail->isArchived())
                        <flux:button variant="primary" icon="arrow-uturn-left" wire:click="restore({{ $detail->id }})" data-testid="cp-detail-restore-btn">กู้คืน</flux:button>
                    @endif
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button" wire:click="closeDetail" data-testid="cp-detail-close-btn">ปิด</flux:button>
                    </flux:modal.close>
                </div>
            </div>
        @else
            <div class="flex flex-col gap-3">
                <flux:text>ไม่พบคู่ค้านี้ในบัญชีของคุณ</flux:text>
                <flux:modal.close>
                    <flux:button variant="ghost" type="button" wire:click="closeDetail">ปิด</flux:button>
                </flux:modal.close>
            </div>
        @endif
    </flux:modal>

    {{-- Create / edit modal --}}
    <flux:modal name="counterparty-form" class="w-full max-w-lg border-t-4 border-t-caution! ">
        <form wire:submit="submitForm" class="flex flex-col gap-4">
            <div class="pe-12">
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">{{ $editingId !== null ? 'แก้ไขคู่ค้า' : 'เพิ่มคู่ค้า' }}</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>

            @error('form')
                <flux:callout variant="danger" data-danger icon="exclamation-triangle" data-testid="cp-form-error-callout">
                    <flux:text>{{ $message }}</flux:text>
                </flux:callout>
            @enderror

            <flux:input wire:model.live.debounce.300ms="name" label="ชื่อคู่ค้า" type="text" maxlength="80" placeholder="เช่น ลูกค้า ข หรือ ร้าน ง" data-testid="cp-name-input" />

            <flux:select wire:model.live="role_hint" label="ประเภท (ไม่บังคับ)" data-testid="cp-role-select">
                @foreach (\App\Domain\Ledger\Counterparty::ROLE_LABELS as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </flux:select>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <flux:input wire:model.live.debounce.300ms="tax_id" label="เลขประจำตัวผู้เสียภาษี (ไม่บังคับ)" type="text" maxlength="30" placeholder="13 หลัก" data-testid="cp-tax-input" />
                <flux:input wire:model.live.debounce.300ms="phone" label="โทรศัพท์ (ไม่บังคับ)" type="text" maxlength="40" placeholder="08x-xxx-xxxx" data-testid="cp-phone-input" />
            </div>
            <flux:input wire:model.live.debounce.300ms="email" label="อีเมล (ไม่บังคับ)" type="text" maxlength="120" placeholder="name@example.com" data-testid="cp-email-input" />
            <flux:input wire:model.live.debounce.300ms="address" label="ที่อยู่ (ไม่บังคับ)" type="text" maxlength="300" data-testid="cp-address-input" />
            <flux:input wire:model.live.debounce.300ms="notes" label="บันทึก (ไม่บังคับ)" type="text" maxlength="500" data-testid="cp-notes-input" />

            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="! $writable" data-testid="cp-submit-btn">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Archive confirm modal --}}
    <flux:modal name="counterparty-archive" class="w-full max-w-lg border-t-4 border-t-caution! ">
        <form wire:submit="submitArchive" class="flex flex-col gap-4">
            <div class="pe-12">
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">เก็บคู่ค้าเข้าคลัง</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            <div class="text-sm">
                <div class="font-medium">{{ $archiveName }}</div>
                <div class="mt-1 text-text-secondary">เก็บถาวรแล้วจะเลือกผูกกับรายการใหม่ไม่ได้ แต่รายการเก่ายังแสดงชื่อเดิมและกู้คืนได้</div>
            </div>
            <flux:error name="archive" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="! $writable" data-testid="cp-archive-submit-btn">ยืนยันเก็บถาวร</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
