@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'icon' => null,
    'iconPosition' => 'left',
    'iconSize' => 18,
    'loadingLabel' => null,
    'loadingTarget' => null,
])

@php
    $variants = [
        'primary' => 'border-transparent bg-primary text-on-primary hover:bg-primary-container focus-visible:ring-primary',
        'secondary' => 'border-outline-variant bg-surface-container-lowest text-on-surface hover:bg-surface-container-low focus-visible:ring-primary',
        'ghost' => 'border-transparent bg-transparent text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface focus-visible:ring-primary',
        'danger' => 'border-transparent bg-error text-on-error hover:bg-error/90 focus-visible:ring-error',
    ];
    $sizes = [
        'sm' => 'h-8 gap-1.5 px-3 font-label text-label-sm max-sm:h-10',
        'md' => 'h-10 gap-2 px-4 font-label text-label-lg max-sm:h-11',
        'lg' => 'h-11 gap-2 px-5 font-label text-label-lg',
    ];
    $classes = 'inline-flex shrink-0 items-center justify-center rounded border transition-colors duration-100 ease-state focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-surface disabled:pointer-events-none disabled:opacity-50 motion-reduce:transition-none '
        .($variants[$variant] ?? $variants['primary']).' '
        .($sizes[$size] ?? $sizes['md']);

    if ($href === null) {
        $classes .= ' disabled:cursor-not-allowed';
    }

    $loadingLabel = $loadingLabel ?? null;
    $isButton = $href === null;
    $showLoading = $isButton && ($type === 'submit' || $loadingTarget !== null || $loadingLabel !== null);
    $gapClass = $size === 'sm' ? 'gap-1.5' : 'gap-2';
    $hole = match ($variant) {
        'primary' => 'primary',
        'danger' => 'error',
        default => 'card',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon && $iconPosition !== 'right')
            <x-ui.icon :name="$icon" :size="$iconSize" />
        @endif
        {{ $slot }}
        @if ($icon && $iconPosition === 'right')
            <x-ui.icon :name="$icon" :size="$iconSize" />
        @endif
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($showLoading)
            @if ($loadingTarget)
                wire:loading.class="is-loading"
                wire:loading.attr="disabled"
                wire:target="{{ $loadingTarget }}"
            @endif
        @endif
        {{ $attributes->merge(['class' => $classes.($showLoading ? ' oathost-button relative' : '')]) }}
    >
        @if ($showLoading)
            <span class="oathost-button__idle inline-flex items-center justify-center {{ $gapClass }}">
                @if ($icon && $iconPosition !== 'right')
                    <x-ui.icon :name="$icon" :size="$iconSize" />
                @endif
                {{ $slot }}
                @if ($icon && $iconPosition === 'right')
                    <x-ui.icon :name="$icon" :size="$iconSize" />
                @endif
            </span>
            <span class="oathost-button__loading absolute inset-0 items-center justify-center {{ $gapClass }}">
                <x-ui.loading.oathost size="xs" :hole="$hole" decorative />
                <span class="sr-only">{{ $loadingLabel ?: 'Loading' }}</span>
            </span>
        @else
            @if ($icon && $iconPosition !== 'right')
                <x-ui.icon :name="$icon" :size="$iconSize" />
            @endif
            {{ $slot }}
            @if ($icon && $iconPosition === 'right')
                <x-ui.icon :name="$icon" :size="$iconSize" />
            @endif
        @endif
    </button>
@endif
