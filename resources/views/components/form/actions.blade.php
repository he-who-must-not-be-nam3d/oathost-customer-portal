@props(['align' => 'right'])

@php
    $alignments = [
        'right' => 'justify-end',
        'left' => 'justify-start',
        'between' => 'justify-between',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-2 border-t border-outline-variant pt-4 '.($alignments[$align] ?? $alignments['right'])]) }}>
    {{ $slot }}
</div>
