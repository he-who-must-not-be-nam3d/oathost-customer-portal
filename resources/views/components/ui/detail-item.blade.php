@props([
    'label',
    'labelClass' => 'text-label-md',
    'valueClass' => 'text-body-md text-on-surface',
    'valueMargin' => 'mt-1',
])

<div {{ $attributes->merge(['class' => 'min-w-0']) }}>
    <dt class="font-label {{ $labelClass }} text-on-surface-variant">{{ $label }}</dt>
    <dd class="{{ $valueMargin }} {{ $valueClass }}">{{ $slot }}</dd>
</div>
