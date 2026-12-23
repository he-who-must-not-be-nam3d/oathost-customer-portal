@props(['framed' => true, 'label' => 'Scrollable table'])

<div
    role="region"
    aria-label="{{ $label }}"
    tabindex="0"
    {{ $attributes->class([
    'relative w-full overflow-x-auto focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary',
    'rounded-md border border-outline-variant bg-surface-container-lowest shadow-card' => $framed,
]) }}>
    <table class="w-full border-collapse text-left text-body-sm text-on-surface">
        {{ $slot }}
    </table>
</div>
