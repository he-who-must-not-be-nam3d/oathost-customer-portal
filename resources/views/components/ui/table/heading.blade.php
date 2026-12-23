@props(['align' => 'left', 'scope' => 'col'])

@php
    $alignments = [
        'left' => 'text-left',
        'center' => 'text-center',
        'right' => 'text-right',
    ];
@endphp

<th scope="{{ $scope }}" {{ $attributes->merge(['class' => 'whitespace-nowrap px-4 py-2.5 font-label text-label-md text-on-surface-variant '.($alignments[$align] ?? $alignments['left'])]) }}>
    {{ $slot }}
</th>
