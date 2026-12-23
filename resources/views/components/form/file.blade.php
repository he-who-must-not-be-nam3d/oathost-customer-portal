@props([
    'name',
    'label' => null,
    'hint' => null,
    'error' => null,
    'id' => null,
    'required' => false,
    'accept' => null,
    'multiple' => false,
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

    <div @class([
        'rounded-md border border-dashed bg-surface-container-low p-4 transition-colors duration-100 ease-state',
        'border-error' => $hasError,
        'border-outline-variant hover:border-primary' => ! $hasError,
    ])>
        <input
            id="{{ $inputId }}"
            name="{{ $name }}"
            type="file"
            @if ($required) required @endif
            @if ($accept) accept="{{ $accept }}" @endif
            @if ($multiple) multiple @endif
            @if ($hasError) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except(['class', 'id', 'name', 'type', 'accept', 'multiple'])->class('block min-h-11 w-full text-body-sm text-on-surface file:mr-3 file:inline-flex file:h-10 file:cursor-pointer file:items-center file:rounded file:border file:border-outline-variant file:bg-surface-container-lowest file:px-3 file:font-label file:text-label-md file:text-on-surface hover:file:bg-surface-container motion-reduce:transition-none') }}
        />
    </div>

    @if ($hasError)
        <p id="{{ $inputId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $inputId }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</div>
