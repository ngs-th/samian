<flux:modal name="recent-writes" variant="flyout" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full! max-w-full! lg:max-w-md!">
    <div x-data="{ panel: { message: '', entries: [], changes: [] } }" x-on:recent-writes.window="panel = $event.detail" class="flex flex-col gap-4">
        <flux:heading size="lg" level="2" class="pe-14" tabindex="-1" autofocus>รายการล่าสุด · {{ $slot }}</flux:heading>
        <div role="status" x-text="panel.message"></div>
        @foreach (['entries' => 'รายการเงิน', 'changes' => 'ประวัติจัดสรร'] as $list => $title)
            <section x-show="!panel.message" @if ($list === 'changes') data-changes tabindex="-1" @endif>
                <flux:heading level="3">{{ $title }}</flux:heading>
                <p x-show="!panel.{{ $list }}.length" class="text-sm text-text-secondary">ยังไม่มีรายการ</p>
                <ol class="divide-y divide-border-subtle">
                    <template x-for="row in panel.{{ $list }}">
                        <li class="py-2 text-sm">
                            <div x-text="row.at" class="text-text-secondary"></div>
                            <span x-text="row.label"></span>
                            <div x-text="row.amount.replaceAll(',', ',\u200b')" class="money text-end [overflow-wrap:normal]"></div>
                        </li>
                    </template>
                </ol>
            </section>
        @endforeach
        <flux:modal.close><flux:button variant="ghost" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 min-h-11">ปิด</flux:button></flux:modal.close>
    </div>
</flux:modal>
