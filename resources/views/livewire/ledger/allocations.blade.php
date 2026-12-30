<div data-testid="allocations-surface" class="flex flex-col gap-5 rounded-xl border border-border-subtle bg-surface-raised p-4 sm:p-5">
    <div class="flex flex-col gap-3">
        @if (! $readOnly)
            <div class="flex justify-end">
                <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="primary" icon="plus" wire:click="openCreate" data-testid="create-bucket-btn">เพิ่มกระเป๋า</flux:button>
            </div>
        @endif
        <flux:callout data-info icon="information-circle" variant="secondary">
            <flux:text size="sm">กระเป๋าคือ "แผนการใช้เงิน" ไม่ใช่เงินอีกก้อน ยอดเงินจริงไม่เปลี่ยนเมื่อแบ่งเงิน</flux:text>
        </flux:callout>
    </div>

    {{-- Three totals + progress --}}
    <div class="grid grid-cols-1 gap-3 lg:grid-cols-3" data-testid="allocation-summary">
        <div class="rounded-lg border border-border-subtle p-3">
            <flux:text size="sm">ยอดเงินจริง (อ้างอิง)</flux:text>
            <div class="mt-1 min-w-0 text-end" data-testid="summary-real"><x-ds.money :satang="$summary['real']" size="stat" /></div>
            <flux:text size="sm" class="mt-1 text-text-secondary">ไม่เปลี่ยนแปลงเมื่อจัดสรร</flux:text>
        </div>
        <div class="rounded-lg border border-border-subtle p-3">
            <flux:text size="sm">จัดสรรแล้ว</flux:text>
            <div class="mt-1 min-w-0 text-end" data-testid="summary-allocated"><x-ds.money :satang="$summary['allocated']" size="stat" /></div>
            <div class="mt-2 flex items-center gap-2">
                <div class="w-full" data-testid="progress-allocated" data-percent="{{ $allocatedPercent }}">
                    <flux:progress :value="$allocatedPercent" />
                </div>
                <span class="money shrink-0 text-xs text-text-secondary">{{ $allocatedPercent }}%</span>
            </div>
        </div>
        <div class="rounded-lg border border-border-subtle p-3">
            <flux:text size="sm">ยังไม่จัดสรร</flux:text>
            <div class="mt-1 min-w-0 text-end" data-testid="summary-unallocated"><x-ds.money :satang="$summary['unallocated']" size="stat" /></div>
            <div class="mt-2 flex items-center gap-2">
                <div class="w-full" data-testid="progress-unallocated" data-percent="{{ max(0, 100 - $allocatedPercent) }}">
                    <flux:progress :value="max(0, 100 - $allocatedPercent)" />
                </div>
                <span class="money shrink-0 text-xs text-text-secondary">{{ max(0, 100 - $allocatedPercent) }}%</span>
            </div>
        </div>
    </div>

    @if ($overAllocated > 0)
        <flux:callout data-info variant="warning" icon="exclamation-triangle" data-testid="over-allocated-warning">
            <flux:text size="sm">จัดสรรเกินเงินจริง <x-ds.money :satang="$overAllocated" mode="reference" /> · ยอดกระเป๋ารวมมากกว่ายอดเงินจริงในบัญชี ควรดึงคืนก่อนบันทึกรายจ่ายใหม่</flux:text>
        </flux:callout>
    @endif

    @if ($buckets === [])
        <x-ds.empty title="ยังไม่มีกระเป๋าจัดสรร" description="แบ่งยอดเงินจริงไว้ตามแผนการใช้เงิน" data-testid="buckets-empty" action="openCreate" button="เพิ่มกระเป๋าแรก" :read-only="$readOnly" />
    @else
        {{-- Desktop table (lg and up) --}}
        <div class="hidden lg:block">
            <flux:table class="w-full" style="table-layout: fixed">
                <flux:table.columns>
                    <flux:table.column>กระเป๋า</flux:table.column>
                    <flux:table.column align="end" class="w-[10.5rem]">จัดสรร</flux:table.column>
                    <flux:table.column align="end" class="w-[10.5rem]">ใช้แล้ว</flux:table.column>
                    <flux:table.column class="w-[10.5rem]">คงเหลือ</flux:table.column>
                    <flux:table.column align="end" class="w-[3.5rem]"><span class="sr-only">จัดการ</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($buckets as $item)
                        <flux:table.row wire:key="bucket-row-{{ $item->id }}">
                            <flux:table.cell variant="strong" class="max-w-0">
                                <span class="flex min-w-0 max-w-full items-baseline gap-1">
                                    <span class="min-w-0 truncate {{ $item->isArchived() ? 'font-normal text-text-secondary' : '' }}">{{ $item->name }}</span>
                                    @if ($item->isArchived())
                                        <x-ds.status>เก็บถาวร</x-ds.status>
                                    @endif
                                </span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <x-ds.money :satang="$allocatedTotal[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-allocated-{{ $item->id }}" />
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <x-ds.money :satang="$used[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-used-{{ $item->id }}" />
                            </flux:table.cell>
                            <flux:table.cell class="max-w-0">
                                <div class="flex w-full min-w-[7rem] flex-col gap-1">
                                    <x-ds.money :satang="$remaining[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-remaining-{{ $item->id }}" />
                                    <div class="flex items-center gap-2">
                                        <div class="w-full" data-testid="bucket-progress-{{ $item->id }}" data-percent="{{ $progress[$item->id] }}">
                                            <flux:progress :value="$progress[$item->id]" />
                                        </div>
                                        <span class="money shrink-0 text-xs text-text-secondary">{{ $progress[$item->id] }}%</span>
                                    </div>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                @if (! $item->isArchived() && ! $readOnly)
                                    <flux:dropdown position="bottom" align="end">
                                        <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" square aria-label="จัดการ {{ $item->name }}" />
                                        <flux:menu>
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
        </div>

        {{-- Mobile/card list (< lg) --}}
        <div class="flex flex-col gap-3 lg:hidden">
            @foreach ($buckets as $item)
                <div wire:key="bucket-mobile-{{ $item->id }}" class="rounded-lg border border-border-subtle bg-surface-base p-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline gap-1">
                                <span class="truncate text-sm font-medium {{ $item->isArchived() ? 'text-text-secondary' : '' }}">{{ $item->name }}</span>
                                @if ($item->isArchived())
                                    <x-ds.status>เก็บถาวร</x-ds.status>
                                @endif
                            </div>
                            <div class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-text-secondary">
                                <span>จัดสรร <x-ds.money :satang="$allocatedTotal[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" /></span>
                                <span>ใช้แล้ว <x-ds.money :satang="$used[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" data-testid="bucket-used-mobile-{{ $item->id }}" /></span>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <x-ds.money :satang="$remaining[$item->id]" :mode="$item->isArchived() ? 'archived' : 'balance'" />
                            @if (! $item->isArchived() && ! $readOnly)
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" square aria-label="จัดการ {{ $item->name }}" />
                                    <flux:menu>
                                        <flux:menu.item icon="arrow-down-tray" wire:click="openFunding({{ $item->id }}, 'allocate')">จัดสรรเงินเข้า</flux:menu.item>
                                        <flux:menu.item icon="arrow-up-tray" wire:click="openFunding({{ $item->id }}, 'withdraw')">ดึงคืน</flux:menu.item>
                                        <flux:menu.item icon="pencil" wire:click="openEdit({{ $item->id }})">เปลี่ยนชื่อ</flux:menu.item>
                                        <flux:menu.item icon="archive-box" wire:click="openArchive({{ $item->id }})">เก็บถาวร</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </div>
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="w-full" data-testid="bucket-progress-mobile-{{ $item->id }}">
                            <flux:progress :value="$progress[$item->id]" />
                        </div>
                        <span class="money shrink-0 text-xs text-text-secondary">{{ $progress[$item->id] }}%</span>
                    </div>
                </div>
            @endforeach
        </div>

        @if (! $readOnly && count($activeBuckets) >= 2)
            <div class="flex justify-end">
                <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" variant="filled" icon="arrows-right-left" wire:click="openMove" data-testid="move-money-btn">ย้ายเงินระหว่างกระเป๋า</flux:button>
            </div>
        @endif
    @endif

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
