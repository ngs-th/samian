@props(['name', 'title', 'tenant', 'method', 'requestId' => null, 'button' => 'ยืนยันบันทึก', 'cancel' => 'ยกเลิก', 'danger' => false, 'blocked' => false, 'buttonId' => null, 'echoId' => null, 'variant' => null, 'errorKey' => null, 'errorId' => null])
<flux:modal :name="$name" :variant="$variant" :closable="false" :dismissible="false" :attributes="$attributes"
    class="min-w-0! p-4! lg:p-6! shadow-none! wrap-anywhere [&_[data-flux-modal-close]_button]:size-11! w-full rounded! border-t-4 border-t-caution! bg-surface-overlay! {{ $variant === 'flyout' ? 'w-full! max-w-full! lg:max-w-lg!' : 'max-w-[min(32rem,calc(100vw-32px))]!' }}">
    @php $unavailable = $blocked || $tenant->readOnly() || $requestId === ''; @endphp
    <form data-confirm="{{ $method }}" data-ws-draft x-on:submit.prevent
        @if ($requestId !== null) data-money="{{ $method }}" data-request="{{ $requestId }}" @endif
        x-init="const dialog = $el.closest('dialog'); dialog.setAttribute('aria-labelledby', '{{ $name }}-title'); dialog.setAttribute('aria-describedby', '{{ $name }}-tenant')"
        class="flex min-w-0 flex-col gap-4">
        <div>
            <flux:subheading size="sm">ตรวจก่อนบันทึก</flux:subheading>
            <flux:heading size="lg" level="3" id="{{ $name }}-title" autofocus tabindex="-1" class="mt-1">{{ $title }}</flux:heading>
        </div>
        <dl id="{{ $name }}-tenant" data-testid="{{ $echoId }}" class="rounded bg-surface-wash px-3 py-2 text-sm lg:grid lg:grid-cols-[10rem_minmax(0,1fr)]">
            <dt>บันทึกเข้าบัญชี</dt><dd class="font-medium">{{ $tenant->badgeLabel() }}</dd>
        </dl>
        @if ($tenant->readOnly())
            <flux:text data-testid="record-readonly-callout">บัญชีนี้อยู่ในโหมดอ่านอย่างเดียว บันทึกรายการไม่ได้</flux:text>
        @endif
        @if ($requestId !== null)
            <x-write-outcome />
        @else
            <div role="status" data-saving wire:ignore hidden tabindex="-1">กำลังบันทึก…</div>
        @endif
        <p data-error-summary id="{{ $name }}-errors" class="empty:hidden text-negative"></p>
        <div data-confirm-body class="flex min-w-0 flex-col gap-4">
            @if ($errorKey && $errors->has($errorKey))
                <p data-confirm-error tabindex="-1" data-testid="{{ $errorId }}" class="text-negative">{{ $errors->first($errorKey) }}</p>
            @endif
            <div data-money-fields class="flex min-w-0 flex-col gap-4">{{ $slot }}</div>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button type="button" variant="ghost" data-cancel aria-disabled="false" class="h-auto! min-h-11 min-w-11 max-w-full grow lg:grow-0 whitespace-normal! py-2">{{ $cancel }}</flux:button>
                <flux:button type="submit" :loading="false" :variant="$danger ? 'danger' : 'primary'" :data-testid="$buttonId"
                    :data-unavailable="$unavailable ? '1' : '0'"
                    :aria-disabled="$unavailable ? 'true' : 'false'"
                    :class="'h-auto! min-h-11 grow lg:grow-0 max-w-full whitespace-normal! py-2 '.($danger ? 'border border-border-control! bg-danger! text-on-danger!' : '')">{{ $button }}</flux:button>
            </div>
        </div>
    </form>
</flux:modal>
