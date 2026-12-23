@props([
    'align' => 'right',
    'width' => 'w-60',
    'label' => null,
])

@php
    $alignments = [
        'left' => 'left-0',
        'right' => 'right-0',
    ];
@endphp

<div
    {{ $attributes->merge(['class' => 'relative']) }}
    x-data="{ open: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape.window="open = false"
>
    {{ $trigger }}

    <div
        x-show="open"
        x-cloak
        x-transition.duration.100ms
        @if ($label) role="menu" aria-label="{{ $label }}" @endif
        class="absolute z-50 mt-2 {{ $alignments[$align] ?? $alignments['right'] }} {{ $width }} rounded-md border border-outline-variant bg-surface-container-lowest p-1 shadow-overlay"
    >
        {{ $slot }}
    </div>
</div>
