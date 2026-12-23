@props(['tone' => 'slate', 'dot' => false])

@php
    $tones = [
        'green' => 'bg-success-container text-on-success-container',
        'success' => 'bg-success-container text-on-success-container',
        'amber' => 'bg-warning-container text-on-warning-container',
        'warning' => 'bg-warning-container text-on-warning-container',
        'red' => 'bg-error-container text-on-error-container',
        'danger' => 'bg-error-container text-on-error-container',
        'error' => 'bg-error-container text-on-error-container',
        'blue' => 'bg-info-container text-on-info-container',
        'info' => 'bg-info-container text-on-info-container',
        'primary' => 'bg-surface-variant text-primary',
        'slate' => 'bg-surface-container-high text-on-surface-variant',
        'neutral' => 'bg-surface-container-high text-on-surface-variant',
    ];
    $dots = [
        'green' => 'bg-success',
        'success' => 'bg-success',
        'amber' => 'bg-warning',
        'warning' => 'bg-warning',
        'red' => 'bg-error',
        'danger' => 'bg-error',
        'error' => 'bg-error',
        'blue' => 'bg-info',
        'info' => 'bg-info',
        'primary' => 'bg-primary',
        'slate' => 'bg-on-surface-variant',
        'neutral' => 'bg-on-surface-variant',
    ];
    $resolved = array_key_exists($tone, $tones) ? $tone : 'slate';
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 font-label text-label-sm '.$tones[$resolved]]) }}>
    @if ($dot)
        <span class="h-1.5 w-1.5 rounded-full {{ $dots[$resolved] }}" aria-hidden="true"></span>
    @endif
    {{ $slot }}
</span>
