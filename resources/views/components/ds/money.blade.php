@props(['satang', 'mode' => 'balance', 'size' => 'table', 'reversed' => false])
@php
    use App\Domain\Ledger\Satang;

    $negative = $satang < 0;
    $prefix = match ($mode) {
        'income' => 'รับเข้า', 'expense' => 'จ่ายออก',
        'transfer' => 'โอน', 'leg' => $negative ? 'โอนออก' : 'โอนเข้า',
        'reversal' => $negative ? 'รายการกลับ เงินออก' : 'รายการกลับ เงินเข้า',
        'balance', 'archived', 'closed' => match ($mode) {
            'closed' => 'บัญชีปิดแล้ว ', 'archived' => 'เก็บถาวร ', default => '',
        }.'ยอดคงเหลือ'.($negative ? 'ติดลบ' : ''),
        'overdue' => 'ยอดเกินกำหนด', 'vat' => 'ภาษีมูลค่าเพิ่ม', 'wht' => 'ภาษีหัก ณ ที่จ่าย',
        'reference' => $negative ? 'ติดลบ' : '',
    };
    $tone = match (true) {
        $reversed, $satang === null, in_array($mode, ['closed', 'archived', 'vat', 'wht'], true) => 'text-text-secondary',
        $mode === 'overdue', $mode === 'expense' && $satang !== 0 => 'text-negative rounded bg-surface-raised px-1',
        $mode === 'income' && $satang !== 0 => 'text-positive rounded bg-surface-raised px-1',
        default => $size === 'hero' ? 'text-text-bright' : 'text-text-primary',
    };
    $sign = match (true) {
        ! $satang, in_array($mode, ['transfer', 'overdue'], true) => '',
        $mode === 'expense' => '− ',
        $mode === 'income' => '+ ',
        $negative => '− ',
        in_array($mode, ['leg', 'reversal'], true) => '+ ',
        default => '',
    };
    $spoken = match ($satang) {
        null => 'ไม่ระบุ', 0 => 'ศูนย์บาท', default => Satang::words(abs($satang)),
    };
    $type = match ($size) {
        'hero' => 'money-hero text-money-hero leading-tight! font-medium tracking-tight lg:text-money-hero-wide',
        'stat' => 'money text-lg font-medium', default => 'money',
    };
    $digits = $satang === null ? '—' : $sign.'฿ '.Satang::toDisplay(abs($satang));
@endphp
<span {{ $attributes->class([$type, $tone, 'inline-block min-w-0 max-w-full text-end tabular-nums whitespace-normal! wrap-normal', 'line-through' => $reversed]) }}><span aria-hidden="true" wire:replace>{!! str_replace(['฿ ', ','], ['฿ <wbr>', ',<wbr>'], e($digits)) !!}</span><span class="sr-only select-none">{{ trim(($reversed ? 'กลับรายการแล้ว ' : '').$prefix.' '.$spoken) }}</span></span>
