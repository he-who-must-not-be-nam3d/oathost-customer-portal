@props([
    'label',
    'value',
    'hint' => null,
    'icon' => null,
    'tone' => 'primary',
    'loading' => false,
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
@endphp

<div {{ $attributes->merge(['class' => 'flex items-start gap-4 rounded-md border border-outline-variant bg-surface-container-lowest p-5 shadow-card']) }}>
    @if ($icon)
        <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded {{ $tones[$resolved] }}">
            <x-ui.icon :name="$icon" :size="20" />
        </span>
    @endif

    <div class="min-w-0 flex-1">
        <p class="font-label text-label-md text-on-surface-variant">{{ $label }}</p>
        <div class="relative mt-1 min-h-10">
            <div class="{{ $loading ? 'invisible' : '' }}">
                <p class="font-headline text-headline-md tabular-nums text-on-surface">{{ $value }}</p>
                @if ($hint)
                    <p class="mt-0.5 text-body-sm text-on-surface-variant">{{ $hint }}</p>
                @endif
            </div>
            @if ($loading)
                <x-ui.loading.overlay class="rounded-md" size="sm" :label="'Loading '.$label" />
            @endif
        </div>
    </div>
</div>
