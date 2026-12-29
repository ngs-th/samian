@props(['satang'])
@php $amount = $satang === null ? '—' : \App\Domain\Ledger\Satang::hero($satang); @endphp
<span class="money wrap-normal" aria-hidden="true">@foreach (explode(',', $amount) as $group)<span class="whitespace-nowrap">{{ $group }}{{ $loop->last ? '' : ',' }}</span>@unless ($loop->last)<wbr>@endunless@endforeach</span>
<span class="sr-only">{{ $amount }}</span>
