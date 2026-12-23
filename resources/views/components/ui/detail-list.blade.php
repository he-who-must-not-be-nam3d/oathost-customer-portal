@props([
    'columns' => 2,
    'gap' => 'normal',
])

@php
    $columnClasses = [
        '1' => 'grid-cols-1',
        '2' => 'sm:grid-cols-2',
        '3' => 'sm:grid-cols-2 lg:grid-cols-3',
        '4' => 'sm:grid-cols-2 xl:grid-cols-4',
    ];
    $gapClasses = [
        'compact' => 'gap-3',
        'normal' => 'gap-5',
    ];
@endphp

<dl {{ $attributes->merge(['class' => 'grid '.($columnClasses[$columns] ?? $columnClasses[2]).' '.($gapClasses[$gap] ?? $gapClasses['normal'])]) }}>
    {{ $slot }}
</dl>
