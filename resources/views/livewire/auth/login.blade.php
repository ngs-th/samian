<div>
    <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
        <form wire:submit="login" class="flex flex-col gap-4">
            <span role="status" wire:loading wire:target="login">กำลังดำเนินการ…</span>
            <flux:heading size="lg" level="1">เข้าสู่ระบบ</flux:heading>

            <x-ds.field wire:model="email" label="อีเมล" type="email" autocomplete="email" placeholder="you@example.com" autofocus />
            <x-ds.field wire:model="password" label="รหัสผ่าน" type="password" autocomplete="current-password" viewable />

            <flux:button type="submit" variant="primary" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 w-full">เข้าสู่ระบบ</flux:button>

            <flux:text size="sm" class="text-center">
                ยังไม่มีบัญชี? <flux:link class="inline-flex min-h-11 min-w-11 items-center lg:min-h-6" href="{{ route('register') }}">สมัครใช้งาน</flux:link>
            </flux:text>
        </form>
    </flux:card>
</div>
