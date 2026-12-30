<div>
    <flux:card class="dark:bg-surface-raised!">
        <form wire:submit="register" class="flex flex-col gap-4">
            <span role="status" wire:loading wire:target="register">กำลังดำเนินการ…</span>
            <flux:heading size="lg" level="1">สมัครใช้งาน</flux:heading>
            <flux:text size="sm">หนึ่งอีเมลใช้ได้ทั้งบัญชีส่วนตัวและบริษัท สลับได้ภายหลัง สร้างแล้วเปลี่ยนประเภทของบัญชีนั้นไม่ได้</flux:text>

            <x-ds.field control="radio" wire:model="tenant_type" variant="segmented" label="บัญชีนี้ใช้สำหรับ" data-wrap-group>
                <flux:radio value="personal" label="ส่วนตัว (บุคคล)" icon="user" />
                <flux:radio value="company" label="บริษัท / ฟรีแลนซ์" icon="building-office" />
            </x-ds.field>

            <x-ds.field wire:model="tenant_name" label="ชื่อบัญชี" type="text" placeholder="เช่น บัญชีของฉัน" autocomplete="organization" />
            <x-ds.field wire:model="email" label="อีเมล" type="email" autocomplete="email" placeholder="you@example.com" />
            <x-ds.field wire:model="password" label="รหัสผ่าน" type="password" autocomplete="new-password" viewable />
            <x-ds.field wire:model="password_confirmation" label="ยืนยันรหัสผ่าน" type="password" autocomplete="new-password" />

            <flux:button type="submit" variant="primary" class="w-full">สมัครและสร้างบัญชี</flux:button>

            <flux:text size="sm" class="text-center">
                มีบัญชีแล้ว? <flux:link href="{{ route('login') }}">เข้าสู่ระบบ</flux:link>
            </flux:text>
        </form>
    </flux:card>
</div>
