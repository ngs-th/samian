<div class="min-w-0 space-y-6" data-testid="settings-surface">
    @if ($resumeReference !== null)
        <div wire:key="build-{{ $resumeReference }}" x-data x-init="$nextTick(() => $wire.completeExport(@js($resumeReference)))" class="hidden" data-testid="export-build-trigger"></div>
    @endif

    <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <flux:heading size="lg" level="2">ส่งออกข้อมูล</flux:heading>
                    <flux:text size="sm" class="mt-1 text-text-secondary">ข้อมูลทั้งหมดของบัญชี {{ $tenant->badgeLabel() }} ในรูปแบบเปิด (ZIP: JSONL + manifest)</flux:text>
                </div>
                <span wire:loading wire:target="createExport" role="status">กำลังสร้างไฟล์…</span>
                <flux:button variant="primary" icon="arrow-down-tray" wire:click="createExport" wire:loading.attr="disabled" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 shrink-0 self-start" data-testid="export-create-btn">สร้างไฟล์ส่งออก</flux:button>
            </div>

            <flux:callout data-info icon="information-circle" variant="secondary" data-testid="export-availability-note">
                <flux:text size="sm">ส่งออกได้เสมอ แม้โควตา AI หมดหรือบัญชีอยู่ในโหมดอ่านอย่างเดียว</flux:text>
            </flux:callout>

            @php $latestJob = $jobs[0] ?? null; @endphp
            @if ($latestJob !== null && $latestJob['status'] === 'building')
                <div class="flex flex-col gap-2 rounded-lg border border-border-subtle p-3 dark:bg-surface-overlay" data-testid="export-building" role="status" aria-live="polite">
                    <div class="flex items-center gap-2 text-sm">
                        <x-ds.status data-testid="export-progress-badge">กำลังสร้าง</x-ds.status>
                        <span class="text-text-secondary">กำลังสร้างไฟล์ ZIP ของบัญชีนี้</span>
                    </div>
                    <flux:progress :value="60" data-testid="export-building-progress" />
                </div>
            @elseif ($latestJob !== null && $latestJob['status'] === 'ready')
                <div class="flex flex-wrap items-center gap-2 rounded-lg border border-border-subtle p-3 text-sm dark:bg-surface-overlay" data-testid="export-ready-summary" role="status" aria-live="polite">
                    <x-ds.status>พร้อมดาวน์โหลด</x-ds.status>
                    <span class="text-text-secondary">{{ $latestJob['records_label'] }} รายการ · {{ $latestJob['size_label'] }} · <span class="money tabular-nums" title="SHA-256 {{ $latestJob['checksum_full'] }}">SHA-256 {{ $latestJob['checksum_short'] }}</span></span>
                    @if ($latestJob['download_url'])
                        <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="$latestJob['download_url']" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control! ms-auto" data-testid="export-latest-download">ดาวน์โหลด</flux:button>
                    @endif
                </div>
            @endif

            @if ($exportError !== null)
                <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="สร้างไฟล์ส่งออกไม่สำเร็จ" data-testid="export-error">
                    <flux:text class="text-text-primary!">{{ $exportError }}</flux:text>
                    <div class="mt-2">
                        <flux:button size="sm" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="arrow-path" wire:click="createExport" data-testid="export-retry-btn">ลองอีกครั้ง</flux:button>
                    </div>
                </flux:callout>
            @elseif ($failed !== null)
                <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="สร้างไฟล์ส่งออกไม่สำเร็จ" data-testid="export-error">
                    <flux:text class="text-text-primary!">{{ $failed['error'] ?? 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ' }}</flux:text>
                    <div class="mt-2">
                        <flux:button size="sm" variant="outline" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 border-border-control!" icon="arrow-path" wire:click="retryExport('{{ $failed['reference'] }}')" data-testid="export-retry-btn">ลองอีกครั้ง</flux:button>
                    </div>
                </flux:callout>
            @endif
        </div>
    </flux:card>

    <flux:card body="divided" :highlight="false" class="min-w-0 rounded! shadow-none! bg-surface-raised! [--flux-card-px:1rem] lg:[--flux-card-px:1.5rem]" data-testid="export-history">
        <flux:card.header class="flex min-w-0 flex-wrap items-center justify-between gap-3">
            <flux:heading size="base" level="3">ประวัติการส่งออก</flux:heading>
            <span class="text-xs text-text-secondary">ไฟล์ที่เคยสร้างของบัญชีนี้</span>
        </flux:card.header>
        <flux:card.body class="min-w-0 [--flux-bleed:var(--flux-card-px)]">
        @if ($jobs === [])
            <x-ds.empty title="ยังไม่มีไฟล์ส่งออก" description="กด “สร้างไฟล์ส่งออก” เพื่อบันทึกชุดข้อมูลเปิดของบัญชีนี้" data-testid="export-empty" :framed="false" />
        @else
            <flux:table bleed class="w-full whitespace-normal! wrap-anywhere [&_td]:whitespace-normal! [&_th]:whitespace-normal!">
                <flux:table.columns>
                    <flux:table.column>สร้างเมื่อ</flux:table.column>
                    <flux:table.column align="end" class="hidden lg:table-cell">จำนวนรายการ</flux:table.column>
                    <flux:table.column class="hidden lg:table-cell">สถานะ</flux:table.column>
                    <flux:table.column class="w-[calc(2.75rem+var(--flux-card-px))] lg:w-[calc(2rem+var(--flux-card-px))]"><span class="sr-only">จัดการ</span></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($jobs as $job)
                        <flux:table.row wire:key="export-row-{{ $job['reference'] }}" data-testid="export-row-{{ $job['reference'] }}">
                            <flux:table.cell variant="strong" class="pe-0! lg:pe-3!">
                                {{ $job['created_label'] }}
                                <div class="lg:hidden mt-1 space-y-1 text-sm text-text-secondary">
                                    <div>จำนวนรายการ {{ $job['records_label'] }}</div>
                                    <div class="flex min-w-0 flex-col gap-1">
                                        <div class="flex min-w-0 flex-wrap items-center gap-2">
                                            <x-ds.status>{{ $job['status_label'] }}</x-ds.status>
                                            @if ($job['status'] === 'building')
                                                <div class="w-full min-w-0">
                                                    <flux:progress :value="45" />
                                                </div>
                                            @endif
                                        </div>
                                        @if ($job['status'] === 'ready')
                                            <span class="block wrap-anywhere text-xs text-text-secondary" title="SHA-256 {{ $job['checksum_full'] }}">
                                                <span class="money tabular-nums">SHA-256 {{ $job['checksum_short'] }}</span> · {{ $job['size_label'] }}
                                            </span>
                                        @elseif ($job['status'] === 'failed')
                                            <span class="block wrap-anywhere text-xs text-text-secondary">{{ $job['error'] ?? 'สร้างไฟล์ส่งออกไม่สำเร็จ' }}</span>
                                        @else
                                            <span class="block text-xs text-text-secondary">กำลังเตรียมไฟล์ JSONL + manifest</span>
                                        @endif
                                    </div>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell align="end" class="hidden lg:table-cell">
                                <span class="money wrap-anywhere tabular-nums" data-testid="export-count-{{ $job['reference'] }}">{{ $job['records_label'] }}</span>
                            </flux:table.cell>
                            <flux:table.cell class="hidden lg:table-cell">
                                <div class="flex min-w-0 flex-col gap-1">
                                    <div class="flex min-w-0 flex-wrap items-center gap-2">
                                        <x-ds.status data-testid="export-status-{{ $job['reference'] }}">{{ $job['status_label'] }}</x-ds.status>
                                        @if ($job['status'] === 'building')
                                            <div class="w-full min-w-0" data-testid="export-progress-{{ $job['reference'] }}">
                                                <flux:progress :value="45" />
                                            </div>
                                        @endif
                                    </div>
                                    @if ($job['status'] === 'ready')
                                        <span class="block wrap-anywhere text-xs text-text-secondary" title="SHA-256 {{ $job['checksum_full'] }}">
                                            <span class="money tabular-nums">SHA-256 {{ $job['checksum_short'] }}</span> · {{ $job['size_label'] }}
                                        </span>
                                    @elseif ($job['status'] === 'failed')
                                        <span class="block wrap-anywhere text-xs text-text-secondary">{{ $job['error'] ?? 'สร้างไฟล์ส่งออกไม่สำเร็จ' }}</span>
                                    @else
                                        <span class="block text-xs text-text-secondary">กำลังเตรียมไฟล์ JSONL + manifest</span>
                                    @endif
                                </div>
                            </flux:table.cell>
                            <flux:table.cell class="ps-0! align-top">
                                @if ($job['status'] === 'ready' && $job['download_url'])
                                    <flux:button variant="outline" icon="arrow-down-tray" square class="size-11! lg:size-8! border-border-control!" :href="$job['download_url']" data-testid="export-download-{{ $job['reference'] }}" aria-label="ดาวน์โหลดไฟล์ {{ $job['created_label'] }}" />
                                @elseif ($job['status'] === 'failed')
                                    <flux:button variant="outline" icon="arrow-path" square class="size-11! lg:size-8! border-border-control!" wire:click="retryExport('{{ $job['reference'] }}')" data-testid="export-retry-{{ $job['reference'] }}" aria-label="ลองอีกครั้ง {{ $job['created_label'] }}" />
                                @endif
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
        </flux:card.body>
    </flux:card>
</div>
