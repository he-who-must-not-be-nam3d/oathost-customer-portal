@props(['name', 'size' => 20, 'label' => null])
@php
    $path = config('icons.'.$name);

    if (! is_string($path)) {
        throw new InvalidArgumentException(sprintf('Unknown icon [%s]. Add it to config/icons.php.', $name));
    }
@endphp

<svg
    {{ $attributes->merge([
        'class' => 'inline-block shrink-0',
        'width' => $size,
        'height' => $size,
        'viewBox' => '0 -960 960 960',
        'fill' => 'currentColor',
    ]) }}
    @if ($label)
        role="img"
        aria-label="{{ $label }}"
    @else
        aria-hidden="true"
        focusable="false"
    @endif
>
    <path d="{{ $path }}" />
</svg>
