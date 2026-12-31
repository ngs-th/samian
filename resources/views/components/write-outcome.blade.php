<div wire:ignore x-data="{ notices: [] }" x-init="$dispatch('outcome-ready')"
    x-on:money-display.window="notices = $event.detail"
    x-bind:class="{ 'mt-10': notices.length && $el.closest('dialog') }"
    class="flex min-w-0 flex-col gap-2 wrap-anywhere not-has-[[data-outcome]]:hidden" data-write-notices>
    <template x-for="notice in notices" :key="notice.key">
        <flux:callout data-caution variant="warning" class="mb-3 min-w-0" x-id="['cancel-note']" x-bind:data-outcome="notice.status">
            <div role="status" x-bind:data-notice-key="notice.key" tabindex="-1" class="scroll-mt-28 text-sm" x-text="notice.text"></div>
            <div class="mt-2 flex flex-wrap gap-2">
                <template x-for="action in notice.actions" :key="action.id">
                    <flux:button type="button" variant="outline" class="border-border-control! h-auto! min-h-11 lg:min-h-6 max-w-full whitespace-normal! py-2"
                        x-bind:data-outcome-action="action.id" x-bind:aria-disabled="action.disabled ? 'true' : 'false'"
                        x-bind:aria-describedby="action.id === 'cancel' ? $id('cancel-note') : null"
                        x-on:click="if (!action.disabled) $dispatch('outcome-action', {key: notice.key, action: action.id})">
                        <span x-text="action.label"></span>
                    </flux:button>
                </template>
            </div>
            <p class="mt-1 text-sm" x-show="notice.actions.some(a => a.id === 'cancel')" x-bind:id="$id('cancel-note')">ถ้ายกเลิก คำขอเดิมจะบันทึกไม่ได้อีก</p>
        </flux:callout>
    </template>
</div>
