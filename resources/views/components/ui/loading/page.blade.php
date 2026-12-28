@props([
    'size' => 'xl',
    'label' => 'Loading',
])

<div
    role="status"
    aria-live="polite"
    {{ $attributes->merge(['class' => 'fixed inset-0 z-[80] flex items-center justify-center bg-surface/90 backdrop-blur-[2px]']) }}
>
    <x-ui.loading.oathost :size="$size" hole="surface" decorative />
    <span class="sr-only">{{ $label }}</span>
</div>
