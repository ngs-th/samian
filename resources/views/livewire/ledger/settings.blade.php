<div class="flex flex-col gap-5" data-testid="settings-surface">
    @if ($resumeReference !== null)
        <div wire:key="build-{{ $resumeReference }}" x-data x-init="$nextTick(() => $wire.completeExport(@js($resumeReference)))" class="hidden" data-testid="export-build-trigger"></div>
    @endif

    <flux:card class="dark:bg-[#141414]!">
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <flux:heading size="lg" level="2">ส่งออกข้อมูล</flux:heading>
                    <flux:text size="sm" class="mt-1 text-[#6b7280] dark:text-[#888888]">ข้อมูลทั้งหมดของบัญชี {{ $tenant->badgeLabel() }} ในรูปแบบเปิด (ZIP: JSONL + manifest)</flux:text>
                </div>
                <flux:button variant="primary" icon="arrow-down-tray" wire:click="createExport" wire:loading.attr="disabled" class="h-auto! max-w-full! shrink-0 self-start whitespace-normal! py-2!" data-testid="export-create-btn">สร้างไฟล์ส่งออก</flux:button>
            </div>

            <flux:callout icon="information-circle" variant="secondary" data-testid="export-availability-note">
                <flux:text size="sm">ส่งออกได้เสมอ แม้โควตา AI หมดหรือบัญชีอยู่ในโหมดอ่านอย่างเดียว</flux:text>
            </flux:callout>

            @php $latestJob = $jobs[0] ?? null; @endphp
            @if ($latestJob !== null && $latestJob['status'] === 'building')
                <div class="flex flex-col gap-2 rounded-lg border border-[#e5e2dd] p-3 dark:border-[#262626] dark:bg-[#1c1c1c]" data-testid="export-building" role="status" aria-live="polite">
                    <div class="flex items-center gap-2 text-sm">
                        <flux:badge size="sm" color="amber" variant="outline" class="text-amber-950! dark:text-amber-200!" data-testid="export-progress-badge">กำลังสร้าง</flux:badge>
                        <span class="text-[#6b7280] dark:text-[#888888]">กำลังสร้างไฟล์ ZIP ของบัญชีนี้</span>
                    </div>
                    <flux:progress :value="60" color="amber" data-testid="export-building-progress" />
                </div>
            @elseif ($latestJob !== null && $latestJob['status'] === 'ready')
                <div class="flex flex-wrap items-center gap-2 rounded-lg border border-[#e5e2dd] p-3 text-sm dark:border-[#262626] dark:bg-[#1c1c1c]" data-testid="export-ready-summary" role="status" aria-live="polite">
                    <flux:badge size="sm" color="green" variant="outline">พร้อมดาวน์โหลด</flux:badge>
                    <span class="text-[#6b7280] dark:text-[#888888]">{{ $latestJob['records_label'] }} รายการ · {{ $latestJob['size_label'] }} · <span class="money tabular-nums" title="SHA-256 {{ $latestJob['checksum_full'] }}">SHA-256 {{ $latestJob['checksum_short'] }}</span></span>
                    @if ($latestJob['download_url'])
                        <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="$latestJob['download_url']" class="ms-auto" data-testid="export-latest-download">ดาวน์โหลด</flux:button>
                    @endif
                </div>
            @endif

            @if ($exportError !== null)
                <flux:callout variant="danger" icon="exclamation-triangle" heading="สร้างไฟล์ส่งออกไม่สำเร็จ" class="[--callout-heading:var(--color-red-800)]! [--callout-text:var(--color-red-900)]! dark:[--callout-heading:var(--color-red-200)]! dark:[--callout-text:var(--color-red-300)]!" data-testid="export-error">
                    <flux:text class="text-red-900! dark:text-red-300!">{{ $exportError }}</flux:text>
                    <div class="mt-2">
                        <flux:button size="sm" variant="outline" icon="arrow-path" wire:click="createExport" data-testid="export-retry-btn">ลองอีกครั้ง</flux:button>
                    </div>
                </flux:callout>
            @elseif ($failed !== null)
                <flux:callout variant="danger" icon="exclamation-triangle" heading="สร้างไฟล์ส่งออกไม่สำเร็จ" class="[--callout-heading:var(--color-red-800)]! [--callout-text:var(--color-red-900)]! dark:[--callout-heading:var(--color-red-200)]! dark:[--callout-text:var(--color-red-300)]!" data-testid="export-error">
                    <flux:text class="text-red-900! dark:text-red-300!">{{ $failed['error'] ?? 'สร้างไฟล์ส่งออกไม่สำเร็จ ข้อมูลของคุณไม่ได้รับผลกระทบ' }}</flux:text>
                    <div class="mt-2">
                        <flux:button size="sm" variant="outline" icon="arrow-path" wire:click="retryExport('{{ $failed['reference'] }}')" data-testid="export-retry-btn">ลองอีกครั้ง</flux:button>
                    </div>
                </flux:callout>
            @endif
        </div>
    </flux:card>

    <div data-testid="export-history">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-3">
            <flux:heading size="base" level="3">ประวัติการส่งออก</flux:heading>
            <span class="text-xs text-[#6b7280] dark:text-[#888888]">ไฟล์ที่เคยสร้างของบัญชีนี้</span>
        </div>

        @if ($jobs === [])
            <flux:card class="dark:bg-[#141414]!" data-testid="export-empty">
                <flux:text>ยังไม่มีไฟล์ส่งออก · กด "สร้างไฟล์ส่งออก" เพื่อบันทึกชุดข้อมูลเปิดของบัญชีนี้</flux:text>
            </flux:card>
        @else
            {{-- Desktop table (lg and up) --}}
            <flux:card class="hidden lg:block dark:bg-[#141414]!">
                <flux:table class="w-full" style="table-layout: fixed">
                    <flux:table.columns>
                        <flux:table.column class="w-[11rem]">สร้างเมื่อ</flux:table.column>
                        <flux:table.column align="end" class="w-[8.5rem]">จำนวนรายการ</flux:table.column>
                        <flux:table.column>สถานะ</flux:table.column>
                        <flux:table.column align="end" class="w-[10rem]"><span class="sr-only">ดาวน์โหลด</span></flux:table.column>
                    </flux:table.columns>
                    <flux:table.rows>
                        @foreach ($jobs as $job)
                            <flux:table.row wire:key="export-row-{{ $job['reference'] }}" data-testid="export-row-{{ $job['reference'] }}">
                                <flux:table.cell class="min-w-0">
                                    <span class="block truncate whitespace-nowrap text-sm" title="{{ $job['created_label'] }}">{{ $job['created_label'] }}</span>
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    <span class="money whitespace-nowrap tabular-nums" data-testid="export-count-{{ $job['reference'] }}">{{ $job['records_label'] }}</span>
                                </flux:table.cell>
                                <flux:table.cell class="min-w-0">
                                    <div class="flex min-w-0 flex-col gap-1">
                                        <div class="flex min-w-0 items-center gap-2">
                                            @if ($job['status'] === 'ready')
                                                <flux:badge size="sm" color="green" variant="outline" class="shrink-0" data-testid="export-status-{{ $job['reference'] }}">{{ $job['status_label'] }}</flux:badge>
                                            @elseif ($job['status'] === 'building')
                                                <flux:badge size="sm" color="amber" variant="outline" class="shrink-0 text-amber-800! dark:text-amber-200!" data-testid="export-status-{{ $job['reference'] }}">{{ $job['status_label'] }}</flux:badge>
                                            @else
                                                <flux:badge size="sm" color="red" variant="outline" class="shrink-0" data-testid="export-status-{{ $job['reference'] }}">{{ $job['status_label'] }}</flux:badge>
                                            @endif
                                            @if ($job['status'] === 'building')
                                                <div class="w-full min-w-0" data-testid="export-progress-{{ $job['reference'] }}">
                                                    <flux:progress :value="45" color="amber" />
                                                </div>
                                            @endif
                                        </div>
                                        @if ($job['status'] === 'ready')
                                            <span class="block truncate whitespace-nowrap text-xs text-[#6b7280] dark:text-[#888888]" title="SHA-256 {{ $job['checksum_full'] }}">
                                                <span class="money tabular-nums">SHA-256 {{ $job['checksum_short'] }}</span> · {{ $job['size_label'] }}
                                            </span>
                                        @elseif ($job['status'] === 'failed')
                                            <span class="block truncate text-xs text-[#6b7280] dark:text-[#888888]">{{ $job['error'] ?? 'สร้างไฟล์ส่งออกไม่สำเร็จ' }}</span>
                                        @else
                                            <span class="block text-xs text-[#6b7280] dark:text-[#888888]">กำลังเตรียมไฟล์ JSONL + manifest</span>
                                        @endif
                                    </div>
                                </flux:table.cell>
                                <flux:table.cell align="end">
                                    @if ($job['status'] === 'ready' && $job['download_url'])
                                        <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="$job['download_url']" data-testid="export-download-{{ $job['reference'] }}">ดาวน์โหลด</flux:button>
                                    @elseif ($job['status'] === 'failed')
                                        <flux:button size="sm" variant="outline" icon="arrow-path" wire:click="retryExport('{{ $job['reference'] }}')" data-testid="export-retry-{{ $job['reference'] }}">ลองอีกครั้ง</flux:button>
                                    @endif
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card>

            {{-- Mobile / tablet cards (< lg) --}}
            <div class="flex flex-col gap-3 lg:hidden">
                @foreach ($jobs as $job)
                    <div wire:key="export-card-{{ $job['reference'] }}" class="flex flex-col gap-2 rounded-xl border border-[#e5e2dd] bg-white p-3 dark:border-[#262626] dark:bg-[#141414]" data-testid="export-card-{{ $job['reference'] }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="truncate whitespace-nowrap text-sm font-medium" title="{{ $job['created_label'] }}">{{ $job['created_label'] }}</div>
                                <div class="mt-0.5 text-xs text-[#6b7280] dark:text-[#888888]">จำนวนรายการ <span class="money whitespace-nowrap tabular-nums text-[#1f2937] dark:text-[#cccccc]">{{ $job['records_label'] }}</span></div>
                            </div>
                            @if ($job['status'] === 'ready')
                                <flux:badge size="sm" color="green" variant="outline" class="shrink-0" data-testid="export-status-mobile-{{ $job['reference'] }}">{{ $job['status_label'] }}</flux:badge>
                            @elseif ($job['status'] === 'building')
                                <flux:badge size="sm" color="amber" variant="outline" class="shrink-0 text-amber-800! dark:text-amber-200!" data-testid="export-status-mobile-{{ $job['reference'] }}">{{ $job['status_label'] }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="red" variant="outline" class="shrink-0" data-testid="export-status-mobile-{{ $job['reference'] }}">{{ $job['status_label'] }}</flux:badge>
                            @endif
                        </div>

                        @if ($job['status'] === 'building')
                            <div class="w-full" data-testid="export-progress-mobile-{{ $job['reference'] }}">
                                <flux:progress :value="45" color="amber" />
                            </div>
                        @elseif ($job['status'] === 'ready')
                            <div class="break-all text-xs text-[#6b7280] dark:text-[#888888]" title="SHA-256 {{ $job['checksum_full'] }}">
                                <span class="money tabular-nums">SHA-256 {{ $job['checksum_short'] }}</span> · {{ $job['size_label'] }}
                            </div>
                        @else
                            <div class="text-xs text-[#6b7280] dark:text-[#888888]">{{ $job['error'] ?? 'สร้างไฟล์ส่งออกไม่สำเร็จ' }}</div>
                        @endif

                        <div class="flex justify-end">
                            @if ($job['status'] === 'ready' && $job['download_url'])
                                <flux:button size="sm" variant="outline" icon="arrow-down-tray" :href="$job['download_url']" data-testid="export-download-mobile-{{ $job['reference'] }}">ดาวน์โหลด</flux:button>
                            @elseif ($job['status'] === 'failed')
                                <flux:button size="sm" variant="outline" icon="arrow-path" wire:click="retryExport('{{ $job['reference'] }}')" data-testid="export-retry-mobile-{{ $job['reference'] }}">ลองอีกครั้ง</flux:button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
