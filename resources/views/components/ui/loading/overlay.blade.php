@props([
    'size' => 'md',
    'hole' => 'card',
    'label' => 'Loading',
    'top' => null,
])

<div
    role="status"
    aria-live="polite"
    {{ $attributes->merge(['class' => 'absolute z-20 flex items-center justify-center bg-surface-container-lowest/90 backdrop-blur-[1px] '.($top ? 'inset-x-0 bottom-0 '.$top : 'inset-0')]) }}
>
    <x-ui.loading.oathost :size="$size" :hole="$hole" decorative />
    <span class="sr-only">{{ $label }}</span>
</div>
