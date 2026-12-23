@props([
    'tone' => 'info',
    'title' => null,
    'icon' => null,
    'dismissible' => false,
])

@php
    $tones = [
        'info' => 'border-outline-variant bg-info-container text-on-info-container',
        'success' => 'border-outline-variant bg-success-container text-on-success-container',
        'warning' => 'border-outline-variant bg-warning-container text-on-warning-container',
        'danger' => 'border-outline-variant bg-error-container text-on-error-container',
    ];
    $icons = [
        'info' => 'info',
        'success' => 'check_circle',
        'warning' => 'warning',
        'danger' => 'error',
    ];
    $resolved = array_key_exists($tone, $tones) ? $tone : 'info';
    $resolvedIcon = $icon ?? $icons[$resolved];
    $role = in_array($resolved, ['warning', 'danger'], true) ? 'alert' : 'status';
@endphp

<div
    role="{{ $role }}"
    @if ($dismissible) x-data="{ shown: true }" x-show="shown" @endif
    {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-md border p-4 '.$tones[$resolved]]) }}
>
    <x-ui.icon :name="$resolvedIcon" :size="20" class="mt-0.5 shrink-0" />

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-label text-label-lg">{{ $title }}</p>
        @endif
        <div @class(['text-body-sm', 'mt-0.5' => $title])>{{ $slot }}</div>
        @isset($actions)
            <div class="mt-3 flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    @if ($dismissible)
        <button type="button" x-on:click="shown = false" class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded hover:bg-black/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary" aria-label="Dismiss">
            <x-ui.icon name="close" :size="18" />
        </button>
    @endif
</div>
