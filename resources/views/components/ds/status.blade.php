@props(['inset' => null])
@php
    $label = trim($slot->toHtml());
    $tone = match ($label) {
        'ร่าง' => 'text-caution! border-dashed!',
        'รอตรวจ', 'ยังไม่ยืนยัน', 'ไม่รู้ผล' => 'text-caution!',
        'ใกล้ครบกำหนด' => 'text-info!',
        'ชำระแล้ว', 'พร้อมดาวน์โหลด' => 'text-positive!',
        'เกินกำหนด', 'เกินกำหนด · ชำระบางส่วน', 'ไม่สำเร็จ', 'สร้างไม่สำเร็จ', 'โควตาหมด' => 'text-negative!',
        default => 'text-text-secondary!',
    };
@endphp
<flux:badge size="sm" color="zinc" :inset="$inset" :attributes="$attributes->class(['max-w-full whitespace-normal! wrap-anywhere rounded! border border-current! bg-surface-raised!', $tone])">{{ $slot }}</flux:badge>
