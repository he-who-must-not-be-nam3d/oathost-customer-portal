@props([
    'label',
    'value',
    'hint' => null,
    'icon' => null,
    'tone' => 'primary',
    'loading' => false,
    'href' => null,
])

@php
    $tones = [
        'primary' => 'bg-surface-variant text-primary',
        'secondary' => 'bg-success-container text-on-success-container',
        'tertiary' => 'bg-info-container text-on-info-container',
        'warning' => 'bg-warning-container text-on-warning-container',
        'error' => 'bg-error-container text-on-error-container',
        'muted' => 'bg-surface-container-high text-on-surface-variant',
    ];
    $resolved = array_key_exists($tone, $tones) ? $tone : 'primary';
    $cardClasses = 'flex items-start gap-4 rounded-md border border-outline-variant bg-surface-container-lowest p-5 shadow-card';
    $linkClasses = $href
        ? ' transition-colors duration-100 ease-state hover:border-primary/40 hover:bg-surface-container-low focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2 focus-visible:ring-offset-surface motion-reduce:transition-none'
        : '';
@endphp

@if ($href)
<a href="{{ $href }}" {{ $attributes->merge(['class' => $cardClasses.$linkClasses]) }}>
@else
<div {{ $attributes->merge(['class' => $cardClasses]) }}>
@endif
    @if ($icon)
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded {{ $tones[$resolved] }}">
            <x-ui.icon :name="$icon" :size="20" />
        </span>
    @endif

    <div class="min-w-0 flex-1">
        <p class="font-label text-label-md text-on-surface-variant">{{ $label }}</p>
        <div class="relative mt-1 min-h-10">
            @if ($loading)
                <div role="status" aria-live="polite">
                    <span class="sr-only">Loading {{ $label }}</span>
                    <x-ui.skeleton class="h-7 w-24" />
                    @if ($hint)
                        <x-ui.skeleton class="mt-2 h-4 w-28" />
                    @endif
                </div>
            @else
                <div>
                    <p class="font-headline text-headline-md tabular-nums text-on-surface">{{ $value }}</p>
                    @if ($hint)
                        <p class="mt-0.5 text-body-sm text-on-surface-variant">{{ $hint }}</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
@if ($href)
</a>
@else
</div>
@endif
