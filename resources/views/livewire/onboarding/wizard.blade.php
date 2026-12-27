<div class="mx-auto w-full max-w-2xl">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1" class="shrink-0">ตั้งต้นบัญชี</flux:heading>
        <flux:badge variant="outline" size="sm" icon="{{ $tenant->icon() }}" class="min-w-0 max-w-full">
            <span class="truncate">{{ $tenant->badgeLabel() }}</span>
        </flux:badge>
    </div>

    <div class="mb-5 flex items-center gap-2" aria-hidden="true">
        @foreach ([1, 2, 3] as $n)
            <div class="h-1 flex-1 rounded-full {{ $n <= $step ? 'bg-action' : 'bg-border-subtle' }}"></div>
        @endforeach
    </div>

    @if ($step === 1)
        <flux:card class="dark:bg-surface-raised!">
            <form wire:submit="nextFromType" class="flex flex-col gap-5">
                <div>
                    <flux:subheading size="sm">ขั้น 1 จาก 3</flux:subheading>
                    <flux:heading size="lg" level="2" class="mt-1">บัญชีนี้ใช้สำหรับ</flux:heading>
                </div>

                <flux:radio.group wire:model="account_type" variant="cards" class="flex flex-col gap-3 sm:flex-row" disabled>
                    <flux:radio value="personal" icon="user" label="ส่วนตัว (บุคคล)" description="เงินส่วนตัว ค่าใช้จ่าย" />
                    <flux:radio value="company" icon="building-office" label="บริษัท / ฟรีแลนซ์" description="รายรับ เอกสาร ภาษี" />
                </flux:radio.group>

                <flux:callout data-info icon="information-circle" variant="secondary">
                    <flux:text>ประเภทบัญชีถูกกำหนดตอนสมัครแล้ว และเปลี่ยนภายหลังไม่ได้</flux:text>
                </flux:callout>

                <flux:input wire:model="tenant_name" label="ชื่อบัญชี" type="text" maxlength="80" placeholder="เช่น บ้านของฉัน" autocomplete="organization" />

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary">ถัดไป</flux:button>
                </div>
            </form>
        </flux:card>
    @elseif ($step === 2)
        <flux:card class="dark:bg-surface-raised!">
            <form wire:submit="completeFirstAccount" class="flex flex-col gap-5">
                <div>
                    <flux:subheading size="sm">ขั้น 2 จาก 3 · บัญชีเงินจริงอันแรก</flux:subheading>
                    <flux:heading size="lg" level="2" class="mt-1">เพิ่มบัญชีเงินจริงอันแรก</flux:heading>
                </div>

                <flux:input wire:model="account_name" label="ชื่อบัญชี" type="text" maxlength="80" placeholder="เช่น กสิกร ออมทรัพย์" />

                <flux:radio.group wire:model.live="account_type_choice" variant="segmented" label="ชนิด" data-wizard-type-group data-wrap-group>
                    <flux:radio value="cash" label="เงินสด" />
                    <flux:radio value="bank" label="ธนาคาร" />
                    <flux:radio value="credit_card" label="บัตรเครดิต" />
                </flux:radio.group>

                <flux:input wire:model="opening_balance" label="{{ $account_type_choice === 'credit_card' ? 'ยอดหนี้ตั้งต้น (฿)' : 'ยอดตั้งต้น (฿)' }}" type="text" inputmode="decimal" placeholder="0.00" description="ใส่ทศนิยมได้ไม่เกิน 2 ตำแหน่ง" />

                @if ($account_type_choice === 'credit_card')
                    <flux:input wire:model="credit_limit" label="วงเงินบัตร (฿) — ไม่บังคับ" type="text" inputmode="decimal" placeholder="เว้นว่างถ้าไม่กำหนด" />
                @endif

                <div class="flex flex-wrap justify-between gap-3">
                    <flux:button type="button" variant="ghost" wire:click="backToType" class="h-auto! min-h-10 whitespace-normal!">ย้อนกลับ</flux:button>
                    <flux:button type="submit" variant="primary" class="h-auto! min-h-10 whitespace-normal!">ถัดไป</flux:button>
                </div>
            </form>
        </flux:card>
    @else
        <flux:card class="dark:bg-surface-raised!">
            <div class="flex flex-col gap-5">
                <div>
                    <flux:subheading size="sm">ขั้น 3 จาก 3 · เชื่อมต่อ (ข้ามได้)</flux:subheading>
                    <flux:heading size="lg" level="2" class="mt-1">พร้อมใช้งานแล้ว</flux:heading>
                    <flux:text size="sm" class="mt-1">เชื่อมต่อ AI agent หรือมือถือได้ภายหลังในหน้าตั้งค่า</flux:text>
                </div>

                <flux:card class="flex items-center justify-between gap-3 dark:bg-surface-overlay!">
                    <div>
                        <flux:heading>เชื่อม AI agent ผ่าน MCP</flux:heading>
                        <flux:subheading size="sm">จะเปิดใช้งานในรอบถัดไป</flux:subheading>
                    </div>
                    <flux:button variant="outline" size="sm" disabled class="h-auto min-h-10 max-w-full min-w-0 whitespace-normal!">ตั้งค่า</flux:button>
                </flux:card>

                <flux:card class="flex flex-wrap items-center justify-between gap-3 dark:bg-surface-overlay!">
                    <div>
                        <flux:heading>จับคู่แอปมือถือ</flux:heading>
                        <flux:subheading size="sm">จะเปิดใช้งานในรอบถัดไป</flux:subheading>
                    </div>
                    <flux:button variant="outline" size="sm" disabled class="h-auto min-h-10 max-w-full min-w-0 whitespace-normal!">ตั้งค่า</flux:button>
                </flux:card>

                <div class="flex flex-wrap justify-between gap-3">
                    <flux:button type="button" variant="ghost" wire:click="finish" class="h-auto! min-h-10 min-w-0 whitespace-normal!">ทำทีหลัง</flux:button>
                    <flux:button type="button" variant="primary" wire:click="finish" class="h-auto! min-h-10 min-w-0 whitespace-normal!">เริ่มใช้งาน</flux:button>
                </div>
            </div>
        </flux:card>
    @endif
</div>
