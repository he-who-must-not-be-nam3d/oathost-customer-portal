@props([
    'name',
    'label' => null,
    'value' => null,
    'hint' => null,
    'error' => null,
    'id' => null,
    'required' => false,
    'rows' => 4,
])

@php
    $inputId = $id ?: 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $describedBy = trim(($hasError ? $inputId.'-error ' : '').(filled($hint) ? $inputId.'-hint' : ''));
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

    <textarea
        id="{{ $inputId }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except(['class', 'id', 'name', 'rows'])->class([
            'block min-h-11 w-full rounded border bg-surface-container-lowest px-3 py-2 text-body-md text-on-surface placeholder:text-on-surface-variant/60 transition-colors duration-100 ease-state focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-0',
            'border-error focus-visible:border-error focus-visible:ring-error' => $hasError,
            'border-outline-variant focus-visible:border-primary focus-visible:ring-primary' => ! $hasError,
        ]) }}
    >{{ $slot->isNotEmpty() ? $slot : old($name, $value) }}</textarea>

    @if ($hasError)
        <p id="{{ $inputId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $inputId }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</div>
