<div data-lazy-content>
    <div hidden data-load-error>
        <flux:callout variant="danger" data-danger icon="exclamation-triangle" heading="โหลดข้อมูลไม่สำเร็จ" role="alert">
            <flux:button variant="outline" class="border-border-control! min-h-11 h-auto! whitespace-normal!" x-on:click="window.location.reload()">ลองอีกครั้ง</flux:button>
        </flux:callout>
    </div>
    <div data-load-wait>
        <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
            <span role="status" class="text-sm text-text-secondary">กำลังโหลดข้อมูล…</span>
            <flux:skeleton.group animate="pulse" class="flex flex-col gap-3">
                <flux:skeleton.line class="w-1/3" />
                <flux:skeleton.line class="w-2/3" />
                <flux:skeleton.line class="w-1/2" />
            </flux:skeleton.group>
        </flux:card>
    </div>
</div>
