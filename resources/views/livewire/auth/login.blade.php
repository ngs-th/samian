<div>
    <flux:card class="dark:bg-surface-raised!">
        <form wire:submit="login" class="flex flex-col gap-4">
            <flux:heading size="lg" level="1">เข้าสู่ระบบ</flux:heading>

            <flux:input wire:model="email" label="อีเมล" type="email" autocomplete="email" placeholder="you@example.com" autofocus />
            <flux:input wire:model="password" label="รหัสผ่าน" type="password" autocomplete="current-password" viewable />

            <flux:button type="submit" variant="primary" class="w-full">เข้าสู่ระบบ</flux:button>

            <flux:text size="sm" class="text-center">
                ยังไม่มีบัญชี? <flux:link href="{{ route('register') }}">สมัครใช้งาน</flux:link>
            </flux:text>
        </form>
    </flux:card>
</div>
