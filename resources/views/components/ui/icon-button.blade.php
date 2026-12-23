@props([
    'icon',
    'label',
    'href' => null,
    'type' => 'button',
    'variant' => 'secondary',
    'size' => 'md',
])

@php
    $variants = [
        'primary' => 'border-transparent bg-primary text-on-primary hover:bg-primary-container focus-visible:ring-primary',
        'secondary' => 'border-outline-variant bg-surface-container-lowest text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface focus-visible:ring-primary',
        'ghost' => 'border-transparent bg-transparent text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface focus-visible:ring-primary',
    ];
    $sizes = [
        'sm' => 'h-8 w-8 max-sm:h-10 max-sm:w-10',
        'md' => 'h-9 w-9 max-sm:h-11 max-sm:w-11',
        'lg' => 'h-10 w-10 max-sm:h-11 max-sm:w-11',
    ];
    $classes = 'inline-flex shrink-0 items-center justify-center rounded border transition-colors duration-100 ease-state focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-surface disabled:pointer-events-none disabled:opacity-50 motion-reduce:transition-none '
        .($variants[$variant] ?? $variants['secondary']).' '
        .($sizes[$size] ?? $sizes['md']);
@endphp

@if ($href)
    <a href="{{ $href }}" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->merge(['class' => $classes]) }}>
        <x-ui.icon :name="$icon" :size="20" />
    </a>
@else
    <button type="{{ $type }}" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->merge(['class' => $classes]) }}>
        <x-ui.icon :name="$icon" :size="20" />
    </button>
@endif
