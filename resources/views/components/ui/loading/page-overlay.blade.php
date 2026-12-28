@props([
    'size' => 'xl',
    'label' => 'Loading page',
])

<div
    x-data="{ show: false }"
    x-on:oathost:page-loading.window="show = $event.detail?.loading === true"
    x-on:pageshow.window="show = false"
    x-show="show"
    x-cloak
    role="status"
    aria-live="polite"
    {{ $attributes->merge(['class' => 'fixed inset-0 z-[100] flex items-center justify-center bg-surface/90 backdrop-blur-[2px]']) }}
>
    <x-ui.loading.oathost :size="$size" hole="surface" decorative />
    <span class="sr-only">{{ $label }}</span>
</div>
