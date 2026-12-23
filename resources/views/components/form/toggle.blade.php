@props([
    'name',
    'label' => null,
    'value' => '1',
    'checked' => false,
    'hint' => null,
    'error' => null,
    'id' => null,
])

@php
    $inputId = $id ?: 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $isChecked = filter_var(old($name, $checked), FILTER_VALIDATE_BOOLEAN);
    $describedBy = trim(($hasError ? $inputId.'-error ' : '').(filled($hint) ? $inputId.'-hint' : ''));
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    <label for="{{ $inputId }}" class="inline-flex cursor-pointer items-start gap-3">
        <span class="relative inline-flex shrink-0">
            <input
                id="{{ $inputId }}"
                name="{{ $name }}"
                type="checkbox"
                value="{{ $value }}"
                class="peer sr-only"
                @checked($isChecked)
                @if ($hasError) aria-invalid="true" @endif
                @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                {{ $attributes->except(['class', 'id', 'name', 'type', 'value']) }}
            />
            <span @class([
                'block h-6 w-11 rounded-full transition-colors duration-150 ease-state peer-focus-visible:ring-2 peer-focus-visible:ring-primary peer-focus-visible:ring-offset-2 peer-focus-visible:ring-offset-surface motion-reduce:transition-none',
                'bg-error' => $hasError,
                'bg-outline-variant' => ! $hasError,
                'peer-checked:bg-primary' => true,
                'peer-checked:bg-error' => $hasError,
            ]) aria-hidden="true"></span>
            <span class="pointer-events-none absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-card transition-transform duration-150 ease-state peer-checked:translate-x-5 motion-reduce:transition-none" aria-hidden="true"></span>
        </span>

        <span class="min-w-0">
            @if ($label)
                <span class="block font-label text-label-lg text-on-surface">{{ $label }}</span>
            @endif
            @if (filled($hint))
                <span id="{{ $inputId }}-hint" class="block text-body-sm text-on-surface-variant">{{ $hint }}</span>
            @endif
            @if ($slot->isNotEmpty())
                {{ $slot }}
            @endif
        </span>
    </label>

    @if ($hasError)
        <p id="{{ $inputId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @endif
</div>
