@props([
    'name',
    'label' => null,
    'options' => [],
    'placeholder' => null,
    'selected' => null,
    'hint' => null,
    'error' => null,
    'id' => null,
    'required' => false,
])

@php
    $inputId = $id ?: 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $describedBy = trim(($hasError ? $inputId.'-error ' : '').(filled($hint) ? $inputId.'-hint' : ''));
    $current = old($name, $selected);
    $placeholderSelected = $current === null || $current === '';
@endphp

<div {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}>
    @if ($label)
        <label for="{{ $inputId }}" class="font-label text-label-lg text-on-surface">
            {{ $label }}
            @if ($required)
                <span class="text-error" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <select
        id="{{ $inputId }}"
        name="{{ $name }}"
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except(['class', 'id', 'name'])->class([
            'block min-h-11 w-full rounded border bg-surface-container-lowest px-3 py-2 text-body-md text-on-surface transition-colors duration-100 ease-state focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-0',
            'border-error focus-visible:border-error focus-visible:ring-error' => $hasError,
            'border-outline-variant focus-visible:border-primary focus-visible:ring-primary' => ! $hasError,
        ]) }}
    >
        @if ($placeholder !== null)
            <option value="" @selected($placeholderSelected)>{{ $placeholder }}</option>
        @endif

        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>

    @if ($hasError)
        <p id="{{ $inputId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $inputId }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</div>
