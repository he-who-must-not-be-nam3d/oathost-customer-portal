@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'icon' => null,
    'iconPosition' => 'left',
    'iconSize' => 18,
    'loadingLabel' => null,
    'loadingTarget' => null,
])

<x-ui.button
    :variant="$variant"
    :size="$size"
    :href="$href"
    :type="$type"
    :icon="$icon"
    :icon-position="$iconPosition"
    :icon-size="$iconSize"
    :loading-label="$loadingLabel"
    :loading-target="$loadingTarget"
    {{ $attributes }}
>{{ $slot }}</x-ui.button>
