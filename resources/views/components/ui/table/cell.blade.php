@props(['align' => 'left', 'nowrap' => false])

@php
    $alignments = [
        'left' => 'text-left',
        'center' => 'text-center',
        'right' => 'text-right',
    ];
@endphp

<td {{ $attributes->class([
    'px-4 py-3 align-middle text-body-sm text-on-surface',
    $alignments[$align] ?? $alignments['left'],
    'whitespace-nowrap' => $nowrap,
]) }}>
    {{ $slot }}
</td>
