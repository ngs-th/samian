@props(['title', 'description' => null, 'state' => 'empty', 'readOnly' => false, 'framed' => true, 'action' => null, 'button' => null, 'buttonId' => null])
<div {{ $attributes->class(['flex min-w-0 flex-col items-start gap-2 wrap-anywhere', 'rounded border border-border-subtle bg-surface-raised p-4' => $framed]) }}>
    <flux:heading level="3" size="base">{{ $title }}</flux:heading>
    @if ($state === 'error')
        <flux:text>ข้อมูลของคุณไม่ได้รับผลกระทบ</flux:text>
    @elseif ($description)
        <flux:text>{{ $description }}</flux:text>
    @endif
    @if ($state === 'error' || $state === 'filtered')
        <flux:button variant="outline" :data-testid="$buttonId" wire:click="{{ $state === 'error' ? '$refresh' : 'clearFilters' }}" class="h-auto! min-h-11 max-w-full whitespace-normal! py-2 border-border-control!">{{ $state === 'error' ? 'ลองอีกครั้ง' : 'ล้างตัวกรอง' }}</flux:button>
    @elseif (! $readOnly && $action)
        <flux:button variant="primary" icon="plus" :data-testid="$buttonId" wire:click="{{ $action }}" class="h-auto! min-h-11 max-w-full whitespace-normal! py-2">{{ $button }}</flux:button>
    @endif
</div>
