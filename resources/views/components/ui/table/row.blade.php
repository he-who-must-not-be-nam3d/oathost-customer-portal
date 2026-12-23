<tr {{ $attributes->merge(['class' => 'transition-colors duration-100 ease-state hover:bg-surface-container-low motion-reduce:transition-none']) }}>
    {{ $slot }}
</tr>
