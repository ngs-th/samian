@props(['label', 'control' => 'input', 'description' => null, 'filter' => false, 'optional' => false, 'errorKey' => null, 'readOnly' => false, 'selected' => null])
@php
    $model = $attributes->whereStartsWith('wire:model')->first() ?? $attributes->get('name');
    $id = $attributes->get('id', 'field-'.(isset($__livewire) ? $__livewire->getId() : 'form').'-'.$model);
    $error = ($errorKey || $model) ? $errors->first($errorKey ?? $model) : null;
    $choice = in_array($control, ['select', 'radio', 'checkbox', 'switch'], true);
    $date = $attributes->get('type') === 'date';
    $described = trim(implode(' ', array_filter([$attributes->get('aria-describedby'), $description ? $id.'-hint' : null, $date ? $id.'-date' : null, $error ? $id.'-error' : null])));
    $attrs = $attributes->except('aria-describedby')->merge(['id' => $id, 'aria-describedby' => $described ?: null, 'aria-invalid' => $error ? 'true' : null]);
    if ($readOnly && ! $choice) {
        $attrs = $attrs->merge(['readonly' => true]);
    }
    $sizing = 'min-w-0 min-h-11! text-base! lg:min-h-10! lg:text-sm!';
@endphp
<flux:field class="min-w-0 wrap-anywhere" data-ds-field>
    <flux:label :for="$id" :class="$filter ? 'sr-only' : 'whitespace-normal!'">{{ $label }}{{ $optional ? ' (ไม่บังคับ)' : '' }}</flux:label>
    @if ($choice && $readOnly)
        <span id="{{ $id }}">{{ $selected }}</span>
    @elseif ($choice)
        <div data-choice class="min-w-0">
            @if ($control === 'select')
                <flux:select :attributes="$attrs->class($sizing)" :invalid="(bool) $error">{{ $slot }}</flux:select>
            @elseif ($control === 'checkbox')
                <flux:checkbox :attributes="$attrs" :aria-label="$label" />
            @elseif ($control === 'switch')
                <flux:switch :attributes="$attrs" :aria-label="$label" />
            @else
                <flux:radio.group :accent="false" :attributes="$attrs" :aria-label="$label" class="flex-wrap! min-w-0 h-auto! gap-2">{{ $slot }}</flux:radio.group>
            @endif
        </div>
        <span hidden data-selection wire:ignore></span>
    @elseif ($control === 'textarea')
        <flux:textarea :attributes="$attrs->class($sizing)" :invalid="(bool) $error" />
    @else
        <flux:input class="[&_button]:size-11! lg:[&_button]:size-8!" :attributes="$attrs" :class:input="$sizing" :invalid="(bool) $error" />
    @endif
    @if ($date)
        <span class="text-sm text-text-secondary" id="{{ $id }}-date" data-thai-date>{{ \App\Domain\Ledger\Satang::thaiDate((string) data_get($__livewire ?? null, $model, $attributes->get('value'))) }}</span>
    @endif
    @if ($description)
        <span class="text-sm text-text-secondary" id="{{ $id }}-hint">{{ $description }}</span>
    @endif
    @if ($error)
        <p class="flex items-start gap-1 text-sm text-negative" id="{{ $id }}-error" data-field-error><flux:icon.exclamation-circle variant="mini" class="shrink-0" />{{ $error }}</p>
    @endif
</flux:field>
