@props([
    'name',
    'legend' => null,
    'options' => [],
    'selected' => null,
    'hint' => null,
    'error' => null,
])

@php
    $groupName = 'field-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $name));
    $resolvedError = $error ?? (isset($errors) ? $errors->first($name) : null);
    $hasError = filled($resolvedError);
    $current = old($name, $selected);
    $describedBy = trim(($hasError ? $groupName.'-error ' : '').(filled($hint) ? $groupName.'-hint' : ''));
@endphp

<fieldset
    {{ $attributes->only('class')->merge(['class' => 'flex flex-col gap-1.5']) }}
    @if ($hasError) aria-invalid="true" @endif
    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
>
    @if ($legend)
        <legend class="font-label text-label-lg text-on-surface">{{ $legend }}</legend>
    @endif

    <div class="flex flex-col gap-2">
        @foreach ($options as $optionValue => $optionLabel)
            @php $optionId = $groupName.'-'.preg_replace('/[^a-zA-Z0-9_-]+/', '-', trim((string) $optionValue)); @endphp
            <label for="{{ $optionId }}" class="flex cursor-pointer items-start gap-2.5 rounded border border-outline-variant bg-surface-container-lowest p-3 transition-colors duration-100 ease-state hover:bg-surface-container-low">
                <input
                    id="{{ $optionId }}"
                    name="{{ $name }}"
                    type="radio"
                    value="{{ $optionValue }}"
                    @checked((string) $current === (string) $optionValue)
                    {{ $attributes->except(['class', 'name'])->class([
                        'mt-0.5 h-4 w-4 shrink-0 accent-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-surface',
                        'border-error' => $hasError,
                        'border-outline' => ! $hasError,
                    ]) }}
                />
                <span class="font-label text-label-lg text-on-surface">{{ $optionLabel }}</span>
            </label>
        @endforeach
    </div>

    @if ($hasError)
        <p id="{{ $groupName }}-error" class="text-body-sm text-error">{{ $resolvedError }}</p>
    @elseif (filled($hint))
        <p id="{{ $groupName }}-hint" class="text-body-sm text-on-surface-variant">{{ $hint }}</p>
    @endif
</fieldset>
