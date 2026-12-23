@props([
    'name',
    'label' => null,
    'value' => '1',
    'checked' => false,
    'hint' => null,
    'error' => null,
    'id' => null,
    'labelClass' => 'text-body-sm text-on-surface',
])

@php
    $inputId = $id ?: 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $isChecked = filter_var(old($name, $checked), FILTER_VALIDATE_BOOLEAN);
    $describedBy = trim(($hasError ? $inputId.'-error ' : '').(filled($hint) ? $inputId.'-hint' : ''));
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    <div class="flex items-start gap-2.5">
        <input
            id="{{ $inputId }}"
            name="{{ $name }}"
            type="checkbox"
            value="{{ $value }}"
            @checked($isChecked)
            @if ($hasError) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except(['class', 'id', 'name', 'type', 'value'])->class([
                'mt-0.5 h-4 w-4 shrink-0 rounded-sm border accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-surface',
                'border-error' => $hasError,
                'border-outline' => ! $hasError,
            ]) }}
        />

        @if ($label || $slot->isNotEmpty())
            <label for="{{ $inputId }}" class="{{ $labelClass }}">
                @if ($label)
                    <span class="font-label text-label-lg">{{ $label }}</span>
                @endif
                @if ($slot->isNotEmpty())
                    <span class="block text-on-surface-variant">{{ $slot }}</span>
                @endif
            </label>
        @endif
    </div>

    @if ($hasError)
        <p id="{{ $inputId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $inputId }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</div>
