@props(['name', 'label' => null, 'hint' => null, 'error' => null, 'for' => null, 'required' => false])

@php
    $fieldId = $for ?: 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $describedBy = trim(($hasError ? $fieldId.'-error ' : '').(filled($hint) ? $fieldId.'-hint' : ''));
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col gap-1.5']) }}>
    @if ($label)
        <label for="{{ $fieldId }}" class="font-label text-label-lg text-on-surface">
            {{ $label }}
            @if ($required)
                <span class="text-error" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    {{ $slot }}

    @if ($hasError)
        <p id="{{ $fieldId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $fieldId }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</div>
