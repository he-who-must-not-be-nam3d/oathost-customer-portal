@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'error' => null,
    'icon' => null,
    'id' => null,
    'required' => false,
    'revealable' => false,
])

@php
    $inputId = $id ?: 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $describedBy = trim(($hasError ? $inputId.'-error ' : '').(filled($hint) ? $inputId.'-hint' : ''));
    $isRevealable = $revealable && $type === 'password';
    $inputClasses = [
        'block min-h-11 w-full rounded border bg-surface-container-lowest px-3 py-2 text-body-md text-on-surface placeholder:text-on-surface-variant/60 transition-colors duration-100 ease-state focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-0 sm:text-body-sm',
        'border-error focus-visible:border-error focus-visible:ring-error' => $hasError,
        'border-outline-variant focus-visible:border-primary focus-visible:ring-primary' => ! $hasError,
        'pl-9' => filled($icon),
        'pr-10' => $isRevealable,
    ];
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

    <div class="relative" @if ($isRevealable) x-data="{ reveal: false }" @endif>
        @if ($icon)
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-on-surface-variant">
                <x-ui.icon :name="$icon" :size="18" />
            </span>
        @endif

        <input
            id="{{ $inputId }}"
            name="{{ $name }}"
            type="{{ $type }}"
            value="{{ old($name, $value) }}"
            @if ($isRevealable) x-bind:type="reveal ? 'text' : 'password'" @endif
            @if ($required) required @endif
            @if ($hasError) aria-invalid="true" @endif
            @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except(['class', 'id', 'name', 'type', 'value'])->class($inputClasses) }}
        />

        @if ($isRevealable)
            <button
                type="button"
                x-on:click="reveal = ! reveal"
                x-bind:aria-label="reveal ? 'Hide password' : 'Show password'"
                aria-label="Show password"
                class="absolute inset-y-0 right-0 flex min-w-10 items-center px-3 text-on-surface-variant transition-colors duration-100 ease-state hover:text-on-surface focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            >
                <x-ui.icon name="visibility" :size="18" x-show="! reveal" />
                <x-ui.icon name="visibility_off" :size="18" x-show="reveal" x-cloak />
            </button>
        @endif
    </div>

    @if ($hasError)
        <p id="{{ $inputId }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $inputId }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</div>
