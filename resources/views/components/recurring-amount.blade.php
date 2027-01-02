@props(['satang', 'nowrap' => false])
@php
    $text = \App\Domain\Ledger\Satang::hero($satang);
    // Zero-width space after each comma keeps one stable text node for Livewire
    // morphs while allowing long amounts to wrap at comma groups on 360px/200%.
    $breakable = str_replace(',', ",\u{200B}", $text);
@endphp
<span class="money wrap-normal {{ $nowrap ? 'lg:whitespace-nowrap' : '' }}" aria-hidden="true">{{ $breakable }}</span>
<span class="sr-only">{{ $text }}</span>
