<div>
    <flux:card :highlight="false" class="shadow-none! rounded! min-w-0 wrap-anywhere dark:bg-surface-raised!">
        <form wire:submit="register" class="flex flex-col gap-4">
            <span role="status" wire:loading wire:target="register">กำลังดำเนินการ…</span>
            <flux:heading size="lg" level="1">สมัครใช้งาน</flux:heading>
            <flux:text size="sm">หนึ่งอีเมลใช้ได้ทั้งบัญชีส่วนตัวและบริษัท สลับได้ภายหลัง สร้างแล้วเปลี่ยนประเภทของบัญชีนั้นไม่ได้</flux:text>

            <x-ds.field control="radio" wire:model="tenant_type" variant="pills" label="บัญชีนี้ใช้สำหรับ">
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="personal" label="ส่วนตัว (บุคคล)" icon="user" />
                <flux:radio class="min-h-11 min-w-11 max-w-full justify-center text-center whitespace-normal! wrap-anywhere lg:min-h-8" value="company" label="บริษัท / ฟรีแลนซ์" icon="building-office" />
            </x-ds.field>

            <x-ds.field wire:model="tenant_name" label="ชื่อบัญชี" type="text" placeholder="เช่น บัญชีของฉัน" autocomplete="organization" />
            <x-ds.field wire:model="email" label="อีเมล" type="email" autocomplete="email" placeholder="you@example.com" />
            <x-ds.field wire:model="password" label="รหัสผ่าน" type="password" autocomplete="new-password" viewable />
            <x-ds.field wire:model="password_confirmation" label="ยืนยันรหัสผ่าน" type="password" autocomplete="new-password" />

            <flux:button type="submit" variant="primary" class="h-auto! min-h-11 min-w-11 max-w-full whitespace-normal! wrap-anywhere py-2 lg:min-h-8 w-full">สมัครและสร้างบัญชี</flux:button>

            <flux:text size="sm" class="text-center">
                มีบัญชีแล้ว? <flux:link class="inline-flex min-h-11 min-w-11 items-center lg:min-h-6" href="{{ route('login') }}">เข้าสู่ระบบ</flux:link>
            </flux:text>
        </form>
    </flux:card>
</div>
