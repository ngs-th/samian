<div class="min-w-0 space-y-6 wrap-anywhere" data-testid="allocations-surface">
    @if (! $readOnly)
        @teleport('#page-actions')
            <div class="min-w-0"><flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" icon="plus" wire:click="openCreate" data-testid="create-bucket-btn">เพิ่มกระเป๋า</flux:button></div>
        @endteleport
    @endif
    <flux:callout data-info icon="information-circle" variant="secondary">
        <flux:text size="sm">กระเป๋าคือ "แผนการใช้เงิน" ไม่ใช่เงินอีกก้อน ยอดเงินจริงไม่เปลี่ยนเมื่อแบ่งเงิน</flux:text>
    </flux:callout>
    <div class="grid grid-cols-1 gap-3 lg:grid-cols-3" data-testid="allocation-summary">
        <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
            <flux:text size="sm">ยอดเงินจริง (อ้างอิง)</flux:text>
            <div class="mt-1 min-w-0 text-end" data-testid="summary-real"><x-ds.money :satang="$summary['real']" size="stat" /></div>
            <flux:text size="sm" class="mt-1 text-text-secondary">ไม่เปลี่ยนแปลงเมื่อจัดสรร</flux:text>
        </flux:card>
        <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
            <flux:text size="sm">จัดสรรแล้ว</flux:text>
            <div class="mt-1 min-w-0 text-end" data-testid="summary-allocated"><x-ds.money :satang="$summary['allocated']" size="stat" /></div>
            <div class="mt-2 flex items-center gap-2">
                <div class="w-full" data-testid="progress-allocated" data-percent="{{ $allocatedPercent }}">
                    <flux:progress :value="$allocatedPercent" />
                </div>
                <span class="money shrink-0 text-xs text-text-secondary">{{ $allocatedPercent }}%</span>
            </div>
        </flux:card>
        <flux:card size="sm" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! wrap-anywhere">
            <flux:text size="sm">ยังไม่จัดสรร</flux:text>
            <div class="mt-1 min-w-0 text-end" data-testid="summary-unallocated"><x-ds.money :satang="$summary['unallocated']" size="stat" /></div>
            <div class="mt-2 flex items-center gap-2">
                <div class="w-full" data-testid="progress-unallocated" data-percent="{{ max(0, 100 - $allocatedPercent) }}">
                    <flux:progress :value="max(0, 100 - $allocatedPercent)" />
                </div>
                <span class="money shrink-0 text-xs text-text-secondary">{{ max(0, 100 - $allocatedPercent) }}%</span>
            </div>
        </flux:card>
    </div>
    @if ($overAllocated > 0)
        <flux:callout data-info variant="warning" icon="exclamation-triangle" data-testid="over-allocated-warning">
            <flux:text size="sm">จัดสรรเกินเงินจริง <x-ds.money :satang="$overAllocated" mode="reference" /> · ยอดกระเป๋ารวมมากกว่ายอดเงินจริงในบัญชี ควรดึงคืนก่อนบันทึกรายจ่ายใหม่</flux:text>
        </flux:callout>
    @endif
    <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]">
        <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <flux:heading level="2">กระเป๋าทั้งหมด</flux:heading>
            @if (! $readOnly && count($activeBuckets) >= 2)
                <flux:card.actions class="m-0! min-w-0 flex-wrap"><flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="filled" icon="arrows-right-left" wire:click="openMove" data-testid="move-money-btn">ย้ายเงินระหว่างกระเป๋า</flux:button></flux:card.actions>
            @endif
        </flux:card.header>
        <flux:card.body class="min-w-0 [--flux-bleed:var(--flux-card-px)]">
        @if ($buckets === [])
            <x-ds.empty :framed="false" title="ยังไม่มีกระเป๋าจัดสรร" description="แบ่งยอดเงินจริงไว้ตามแผนการใช้เงิน" data-testid="buckets-empty" action="openCreate" button="เพิ่มกระเป๋าแรก" :read-only="$readOnly" />
        @else
            <flux:table bleed class="w-full whitespace-normal! wrap-anywhere [&_td]:whitespace-normal! [&_th]:whitespace-normal!">
                <flux:table.columns>
                    <flux:table.column>กระเป๋า</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">จัดสรร</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">ใช้แล้ว</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">คงเหลือ</flux:table.column>
                    <flux:table.column class="w-[calc(2.75rem+var(--flux-card-px))] lg:w-[calc(2rem+var(--flux-card-px))]"><span class="sr-only">จัดการ</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($buckets as $item)
                        <flux:table.row wire:key="bucket-row-{{ $item->id }}">
                            <flux:table.cell variant="strong" class="pe-0! lg:pe-3!">
                                {{ $item->name }}
                                @if ($item->isArchived()) <x-ds.status>เก็บถาวร</x-ds.status> @endif
                                <dl class="mt-2 space-y-1 text-sm lg:hidden">
                                    <div class="flex flex-wrap justify-between gap-x-2"><dt>จัดสรร</dt><dd class="min-w-0 max-w-full"><x-ds.money :satang="$allocatedTotal[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" /></dd></div>
                                    <div class="flex flex-wrap justify-between gap-x-2"><dt>ใช้แล้ว</dt><dd class="min-w-0 max-w-full"><x-ds.money :satang="$used[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" /></dd></div>
                                    <div class="flex flex-wrap justify-between gap-x-2"><dt>คงเหลือ</dt><dd class="min-w-0 max-w-full"><x-ds.money :satang="$remaining[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" /></dd></div>
                                </dl>
                                <div class="mt-2 lg:hidden"><flux:progress :value="$progress[$item->id]" /><span class="text-xs text-text-secondary">{{ $progress[$item->id] }}%</span></div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="hidden lg:table-cell"><x-ds.money :satang="$allocatedTotal[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-allocated-{{ $item->id }}" /></flux:table.cell>
                            <flux:table.cell align="end" class="hidden lg:table-cell"><x-ds.money :satang="$used[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-used-{{ $item->id }}" /></flux:table.cell>
                            <flux:table.cell align="end" class="hidden lg:table-cell">
                                <div class="flex w-full min-w-0 flex-col gap-1">
                                    <x-ds.money :satang="$remaining[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-remaining-{{ $item->id }}" />
                                    <div class="flex items-center gap-2">
                                        <div class="w-full" data-testid="bucket-progress-{{ $item->id }}" data-percent="{{ $progress[$item->id] }}">
                                            <flux:progress :value="$progress[$item->id]" />
                                        </div>
                                        <span class="money shrink-0 text-xs text-text-secondary">{{ $progress[$item->id] }}%</span>
                                    </div>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="ps-0! align-top">
                                @if (! $item->isArchived() && ! $readOnly)
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" icon="ellipsis-horizontal" square class="size-11! lg:size-8!" aria-label="จัดการ {{ $item->name }}" />
                                        <flux:menu class="min-w-0! w-56 max-w-[90vw] [&_[data-flux-menu-item]]:min-h-11 lg:[&_[data-flux-menu-item]]:min-h-8 [&_[data-flux-menu-item]]:whitespace-normal! [&_[data-flux-menu-item]]:wrap-anywhere">
                                            <flux:menu.item icon="arrow-down-tray" wire:click="openFunding({{ $item->id }}, 'allocate')">จัดสรรเงินเข้า</flux:menu.item>
                                            <flux:menu.item icon="arrow-up-tray" wire:click="openFunding({{ $item->id }}, 'withdraw')">ดึงคืน</flux:menu.item>
                                            <flux:menu.item icon="pencil" wire:click="openEdit({{ $item->id }})">เปลี่ยนชื่อ</flux:menu.item>
                                            <flux:menu.item icon="archive-box" wire:click="openArchive({{ $item->id }})">เก็บถาวร</flux:menu.item>
                                        </flux:menu>
                                    </flux:dropdown>
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
        </flux:card.body>
    </flux:card>

    <section class="mt-6 min-w-0 wrap-anywhere" data-testid="allocation-history">
        <flux:heading level="2">ประวัติจัดสรรล่าสุด</flux:heading>
        @if ($history === null)
            <x-ds.empty title="โหลดรายการไม่สำเร็จ" state="error" :framed="false" />
        @elseif (! $history)
            <x-ds.empty title="ยังไม่มีรายการ" description="ประวัติจะแสดงเมื่อจัดสรร ดึงคืน หรือย้ายเงิน" :framed="false" />
        @else
            <ol class="divide-y divide-border-subtle">
                @foreach ($history as $change)
                    <li class="flex flex-wrap justify-between gap-2 py-2 text-sm">
                        <span>
                            <time datetime="{{ $change['at'] }}">{{ str_replace('T', ' ', substr($change['at'], 0, 16)) }}</time>
                            · {{ $change['label'] }}
                        </span>
                        <x-ds.money :satang="$change['amount']" mode="reference" />
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    {{-- Create modal --}}
    <x-ds.confirm name="bucket-create" :tenant="$tenant" method="submitCreate" title="เพิ่มกระเป๋าจัดสรร">
        <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="create-echo">
            <div>กระเป๋าคือแผนการใช้เงิน ไม่ใช่เงินอีกก้อน · ยอดเงินจริงไม่เปลี่ยน</div>
        </div>
        <x-ds.field wire:model.live.debounce.300ms="name" label="ชื่อกระเป๋า" type="text" maxlength="80" placeholder="เช่น ภาษีสำรอง" />
    </x-ds.confirm>

    {{-- Rename modal --}}
    <x-ds.confirm name="bucket-rename" :tenant="$tenant" method="submitRename" title="เปลี่ยนชื่อกระเป๋า">
        @if ($editing)
            <div class="text-sm text-text-secondary">
                ชื่อเดิม: {{ $editing->name }} → ชื่อใหม่: {{ $editing !== null ? ($editing_name !== '' ? $editing_name : '—') : '—' }}
            </div>
        @endif
        <x-ds.field wire:model.live.debounce.300ms="editing_name" label="ชื่อใหม่" type="text" maxlength="80" />
    </x-ds.confirm>

    {{-- Archive modal --}}
    <x-ds.confirm name="bucket-archive" :tenant="$tenant" method="submitArchive" title="เก็บถาวรกระเป๋า" danger error-key="archive">
        @if ($archiving)
            <div class="text-sm">
                <div class="font-medium">{{ $archiving->name }}</div>
                <div class="mt-1 text-text-secondary">
                    ยอดในกระเป๋า <x-ds.money :satang="$archiving->balanceSatang" mode="reference" /> → เก็บถาวร (ยอดต้องเป็น ฿ 0.00)
                </div>
            </div>
        @endif
    </x-ds.confirm>

    {{-- Funding modal (allocate / withdraw) --}}
    <x-ds.confirm name="bucket-funding" :tenant="$tenant" method="submitFunding" :title="$funding_direction === 'withdraw' ? 'ดึงคืนจากกระเป๋า' : 'จัดสรรเงินเข้ากระเป๋า'" :request-id="$fundingRequest">
        @if ($fundingBucket)
            <div class="text-sm text-text-secondary">
                กระเป๋า: <strong class="text-text-primary">{{ $fundingBucket->name }}</strong>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="funding-echo">
                <div>กระเป๋า: <x-ds.money :satang="$fundingEcho['bucketBefore']" mode="reference" /> → <x-ds.money :satang="$fundingEcho['bucketAfter']" mode="reference" /></div>
                <div>ยังไม่จัดสรร: <x-ds.money :satang="$fundingEcho['unallocatedBefore']" mode="reference" /> → <x-ds.money :satang="$fundingEcho['unallocatedAfter']" mode="reference" /></div>
                <div class="mt-1 text-xs text-text-secondary">ยอดเงินจริงไม่เปลี่ยน</div>
            </div>
        @endif
        <x-ds.field wire:model.live.debounce.300ms="funding_amount" label="จำนวนเงิน (฿)" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" />
    </x-ds.confirm>

    {{-- Move modal --}}
    <x-ds.confirm name="bucket-move" :tenant="$tenant" method="submitMove" title="ย้ายเงินระหว่างกระเป๋า" :request-id="$moveRequest">
        <x-ds.field control="select" wire:model.live="move_from" label="จากกระเป๋า">
            <option value="">เลือกกระเป๋าต้นทาง</option>
            @foreach ($activeBuckets as $b)
                <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Domain\Ledger\Satang::hero($b->balanceSatang) }})</option>
            @endforeach
        </x-ds.field>
        <x-ds.field control="select" wire:model.live="move_to" label="ไปกระเป๋า">
            <option value="">เลือกกระเป๋าปลายทาง</option>
            @foreach ($activeBuckets as $b)
                <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Domain\Ledger\Satang::hero($b->balanceSatang) }})</option>
            @endforeach
        </x-ds.field>
        <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="move-echo">
            <div>{{ $moveEcho['from'] }}: <x-ds.money :satang="$moveEcho['fromBefore']" mode="reference" /> → <x-ds.money :satang="$moveEcho['fromAfter']" mode="reference" /></div>
            <div>{{ $moveEcho['to'] }}: <x-ds.money :satang="$moveEcho['toBefore']" mode="reference" /> → <x-ds.money :satang="$moveEcho['toAfter']" mode="reference" /></div>
            <div class="mt-1 text-xs text-text-secondary">จัดสรรรวม: <x-ds.money :satang="$moveEcho['allocated']" mode="reference" /> (ไม่เปลี่ยน) · ยอดเงินจริงไม่เปลี่ยน</div>
        </div>
        <x-ds.field wire:model.live.debounce.300ms="moving_amount" label="จำนวนเงิน (฿)" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" />
    </x-ds.confirm>
</div>
