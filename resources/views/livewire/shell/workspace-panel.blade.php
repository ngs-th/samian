<div>
    <flux:modal name="ws-add" :closable="false" class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full max-w-[min(32rem,calc(100vw-32px))]! rounded!" data-testid="ws-add-modal">
        @if ($type)
            <form wire:submit="create" class="flex flex-col gap-4" data-testid="ws-add-form" data-ws-add-form>
                <flux:heading size="lg" level="2" id="ws-add-title" autofocus tabindex="-1" data-testid="ws-add-title">{{ $typeTitle }}</flux:heading>

                <x-ds.field wire:model="name" label="ชื่อบัญชี" type="text" maxlength="80" autocomplete="off" data-testid="ws-add-name" />

                @if ($addError)
                    <flux:callout variant="danger" data-danger icon="exclamation-triangle" data-testid="ws-add-error">
                        <flux:text>{{ $addError }}</flux:text>
                    </flux:callout>
                @endif

                <flux:callout data-info icon="information-circle" variant="secondary" data-testid="ws-add-notice">
                    <flux:text>ข้อมูลแยกจากบัญชี {{ $sourceBadge }} สร้างแล้วเปลี่ยนเป็นบัญชี{{ $type === 'company' ? 'ส่วนตัว' : 'บริษัท' }}ไม่ได้</flux:text>
                </flux:callout>

                <div class="flex flex-wrap justify-end gap-2">
                    <flux:modal.close>
                        <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" type="button" variant="ghost" data-testid="ws-add-cancel">ยกเลิก</flux:button>
                    </flux:modal.close>
                    {{-- No wire:loading.attr here: Livewire already disables the form's submit button while the request runs
                         and enables it again when the request ends. A second attribute restored its captured state after the end. --}}
                    <flux:button class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8" type="submit" variant="primary" wire:target="create" data-testid="ws-add-submit">
                        <span wire:loading.remove wire:target="create">สร้างบัญชี</span>
                        <span wire:loading wire:target="create">กำลังสร้าง…</span>
                    </flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
