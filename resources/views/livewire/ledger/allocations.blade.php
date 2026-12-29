<div data-testid="allocations-surface" class="flex flex-col gap-5 rounded-xl border border-border-subtle bg-surface-raised p-4 sm:p-5">
    <div class="flex flex-col gap-3">
        @if (! $readOnly)
            <div class="flex justify-end">
                <flux:button variant="primary" icon="plus" wire:click="openCreate" data-testid="create-bucket-btn">เพิ่มกระเป๋า</flux:button>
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
            <div class="money mt-1 text-lg font-medium whitespace-nowrap" data-testid="summary-real">{{ \App\Domain\Ledger\Satang::hero($summary['real']) }}</div>
            <flux:text size="sm" class="mt-1 text-text-secondary">ไม่เปลี่ยนแปลงเมื่อจัดสรร</flux:text>
        </div>
        <div class="rounded-lg border border-border-subtle p-3">
            <flux:text size="sm">จัดสรรแล้ว</flux:text>
            <div class="money mt-1 text-lg font-medium whitespace-nowrap" data-testid="summary-allocated">{{ \App\Domain\Ledger\Satang::hero($summary['allocated']) }}</div>
            <div class="mt-2 flex items-center gap-2">
                <div class="w-full" data-testid="progress-allocated" data-percent="{{ $allocatedPercent }}">
                    <flux:progress :value="$allocatedPercent" />
                </div>
                <span class="money shrink-0 text-xs text-text-secondary">{{ $allocatedPercent }}%</span>
            </div>
        </div>
        <div class="rounded-lg border border-border-subtle p-3">
            <flux:text size="sm">ยังไม่จัดสรร</flux:text>
            <div class="money mt-1 text-lg font-medium whitespace-nowrap" data-testid="summary-unallocated">{{ \App\Domain\Ledger\Satang::hero($summary['unallocated']) }}</div>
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
            <flux:text size="sm">จัดสรรเกินเงินจริง <span class="money font-medium">{{ \App\Domain\Ledger\Satang::hero($overAllocated) }}</span> · ยอดกระเป๋ารวมมากกว่ายอดเงินจริงในบัญชี ควรดึงคืนก่อนบันทึกรายจ่ายใหม่</flux:text>
        </flux:callout>
    @endif

    @if ($buckets === [])
        <div class="rounded-lg border border-dashed border-border-subtle px-4 py-8 text-center" data-testid="buckets-empty">
            <flux:text>ยังไม่มีกระเป๋าจัดสรร</flux:text>
            @if (! $readOnly)
                <div class="mt-3">
                    <flux:button variant="primary" icon="plus" wire:click="openCreate" class="h-auto! min-h-10 max-w-full whitespace-normal! py-2">เพิ่มกระเป๋าแรก</flux:button>
                </div>
            @endif
        </div>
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
                                        <span class="shrink-0 whitespace-nowrap font-normal text-text-secondary">(เก็บถาวร)</span>
                                    @endif
                                </span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <span class="money whitespace-nowrap {{ $item->isArchived() ? 'text-text-secondary' : '' }}" data-testid="bucket-allocated-{{ $item->id }}">{{ \App\Domain\Ledger\Satang::hero($allocatedTotal[$item->id]) }}</span>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <span class="money whitespace-nowrap {{ $item->isArchived() ? 'text-text-secondary' : '' }}" data-testid="bucket-used-{{ $item->id }}">{{ \App\Domain\Ledger\Satang::hero($used[$item->id]) }}</span>
                            </flux:table.cell>
                            <flux:table.cell class="max-w-0">
                                <div class="flex w-full min-w-[7rem] flex-col gap-1">
                                    <span class="money whitespace-nowrap tabular-nums {{ $item->isArchived() ? 'text-text-secondary' : '' }}" data-testid="bucket-remaining-{{ $item->id }}">{{ \App\Domain\Ledger\Satang::hero($remaining[$item->id]) }}</span>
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
                                    <span class="shrink-0 whitespace-nowrap text-xs font-normal text-text-secondary">(เก็บถาวร)</span>
                                @endif
                            </div>
                            <div class="mt-0.5 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-text-secondary">
                                <span>จัดสรร <span class="money whitespace-nowrap text-text-primary">{{ \App\Domain\Ledger\Satang::hero($allocatedTotal[$item->id]) }}</span></span>
                                <span>ใช้แล้ว <span class="money whitespace-nowrap text-text-primary" data-testid="bucket-used-mobile-{{ $item->id }}">{{ \App\Domain\Ledger\Satang::hero($used[$item->id]) }}</span></span>
                            </div>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <span class="money text-sm {{ $item->isArchived() ? 'text-text-secondary' : '' }}">{{ \App\Domain\Ledger\Satang::hero($remaining[$item->id]) }}</span>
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
                <flux:button variant="filled" icon="arrows-right-left" wire:click="openMove" data-testid="move-money-btn">ย้ายเงินระหว่างกระเป๋า</flux:button>
            </div>
        @endif
    @endif

    <section class="mt-6 min-w-0 wrap-anywhere" data-testid="allocation-history">
        <flux:heading level="2">ประวัติจัดสรรล่าสุด</flux:heading>
        @if ($history === null)
            <flux:text>โหลดรายการไม่สำเร็จ ลองอีกครั้ง</flux:text>
        @elseif (! $history)
            <flux:text>ยังไม่มีรายการ</flux:text>
        @else
            <ol class="divide-y divide-border-subtle">
                @foreach ($history as $change)
                    <li class="flex flex-wrap justify-between gap-2 py-2 text-sm">
                        <span>
                            <time datetime="{{ $change['at'] }}">{{ str_replace('T', ' ', substr($change['at'], 0, 16)) }}</time>
                            · {{ $change['label'] }}
                        </span>
                        <span class="money text-end [overflow-wrap:normal]">{{ str_replace(',', ",\u{200B}", $change['amount']) }}</span>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>

    {{-- Create modal --}}
    <flux:modal name="bucket-create" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form wire:submit="submitCreate" class="flex flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">เพิ่มกระเป๋าจัดสรร</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="create-echo">
                <div>กระเป๋าคือแผนการใช้เงิน ไม่ใช่เงินอีกก้อน · ยอดเงินจริงไม่เปลี่ยน</div>
            </div>
            <flux:input wire:model.live.debounce.300ms="name" label="ชื่อกระเป๋า" type="text" maxlength="80" placeholder="เช่น ภาษีสำรอง" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Rename modal --}}
    <flux:modal name="bucket-rename" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form wire:submit="submitRename" class="flex flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">เปลี่ยนชื่อกระเป๋า</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            @if ($editing)
                <div class="text-sm text-text-secondary">
                    ชื่อเดิม: {{ $editing->name }} → ชื่อใหม่: {{ $editing !== null ? ($editing_name !== '' ? $editing_name : '—') : '—' }}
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

    {{-- Archive modal --}}
    <flux:modal name="bucket-archive" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form wire:submit="submitArchive" class="flex flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">เก็บถาวรกระเป๋า</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            @if ($archiving)
                <div class="text-sm">
                    <div class="font-medium">{{ $archiving->name }}</div>
                    <div class="mt-1 text-text-secondary">
                        ยอดในกระเป๋า <span class="money">{{ \App\Domain\Ledger\Satang::hero($archiving->balanceSatang) }}</span> → เก็บถาวร (ยอดต้องเป็น ฿ 0.00)
                    </div>
                </div>
            @endif
            <flux:error name="archive" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary">ยืนยันบันทึก</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Funding modal (allocate / withdraw) --}}
    <flux:modal name="bucket-funding" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form data-money="submitFunding" data-request="{{ $fundingRequest }}" data-ws-draft x-on:submit.prevent class="flex flex-col gap-4">
            <x-write-outcome />
            <div data-money-fields class="flex min-w-0 flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">{{ $funding_direction === 'withdraw' ? 'ดึงคืนจากกระเป๋า' : 'จัดสรรเงินเข้ากระเป๋า' }}</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            @if ($fundingBucket)
                <div class="text-sm text-text-secondary">
                    กระเป๋า: <strong class="text-text-primary">{{ $fundingBucket->name }}</strong>
                </div>
                <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="funding-echo">
                    <div>กระเป๋า: <span class="money">{{ $fundingEcho['bucketBefore'] }}</span> → <span class="money">{{ $fundingEcho['bucketAfter'] }}</span></div>
                    <div>ยังไม่จัดสรร: <span class="money">{{ $fundingEcho['unallocatedBefore'] }}</span> → <span class="money">{{ $fundingEcho['unallocatedAfter'] }}</span></div>
                    <div class="mt-1 text-xs text-text-secondary">ยอดเงินจริงไม่เปลี่ยน</div>
                </div>
            @endif
            <flux:input wire:model.live.debounce.300ms="funding_amount" label="จำนวนเงิน (฿)" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="$tenant->readOnly() || $fundingRequest === ''">ยืนยันบันทึก</flux:button>
            </div>
            </div>
        </form>
    </flux:modal>

    {{-- Move modal --}}
    <flux:modal name="bucket-move" class="w-full max-w-lg border-t-4 border-t-caution!">
        <form data-money="submitMove" data-request="{{ $moveRequest }}" data-ws-draft x-on:submit.prevent class="flex flex-col gap-4">
            <x-write-outcome />
            <div data-money-fields class="flex min-w-0 flex-col gap-4">
            <div>
                <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
                <flux:heading size="lg" level="3" class="mt-1">ย้ายเงินระหว่างกระเป๋า</flux:heading>
            </div>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm">
                บันทึกเข้าบัญชี <strong>{{ $tenant->badgeLabel() }}</strong>
            </div>
            <flux:select wire:model.live="move_from" label="จากกระเป๋า">
                <option value="">เลือกกระเป๋าต้นทาง</option>
                @foreach ($activeBuckets as $b)
                    <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Domain\Ledger\Satang::hero($b->balanceSatang) }})</option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="move_to" label="ไปกระเป๋า">
                <option value="">เลือกกระเป๋าปลายทาง</option>
                @foreach ($activeBuckets as $b)
                    <option value="{{ $b->id }}">{{ $b->name }} ({{ \App\Domain\Ledger\Satang::hero($b->balanceSatang) }})</option>
                @endforeach
            </flux:select>
            <div class="rounded-lg bg-surface-wash px-3 py-2 text-sm" data-testid="move-echo">
                <div>{{ $moveEcho['from'] }}: <span class="money">{{ $moveEcho['fromBefore'] }}</span> → <span class="money">{{ $moveEcho['fromAfter'] }}</span></div>
                <div>{{ $moveEcho['to'] }}: <span class="money">{{ $moveEcho['toBefore'] }}</span> → <span class="money">{{ $moveEcho['toAfter'] }}</span></div>
                <div class="mt-1 text-xs text-text-secondary">จัดสรรรวม: <span class="money">{{ $moveEcho['allocated'] }}</span> (ไม่เปลี่ยน) · ยอดเงินจริงไม่เปลี่ยน</div>
            </div>
            <flux:input wire:model.live.debounce.300ms="moving_amount" label="จำนวนเงิน (฿)" type="text" inputmode="decimal" placeholder="0.00" description="ทศนิยมไม่เกิน 2 ตำแหน่ง" />
            <div class="flex flex-wrap justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">ยกเลิก</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" :disabled="$tenant->readOnly() || $moveRequest === ''">ยืนยันบันทึก</flux:button>
            </div>
            </div>
        </form>
    </flux:modal>
</div>
