@props(['href' => null, 'size' => 'sm'])
@php
    $brandName = config('portal.brand.name', 'Oathost');
    $brandHost = config('portal.brand.host', 'my.oathost.com');
    $link = $href ?? (auth()->check() ? route('dashboard') : route('login'));
    $isLarge = $size === 'lg';
    $markClasses = $isLarge ? 'h-10 w-10' : 'h-9 w-9';
    $markIconClasses = $isLarge ? 'h-6 w-6' : 'h-5 w-5';
    $nameClasses = $isLarge ? 'text-headline-sm' : 'text-title-lg';
@endphp

<a href="{{ $link }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-3 rounded px-2 py-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary']) }}>
    <span class="flex shrink-0 items-center justify-center rounded bg-primary text-on-primary {{ $markClasses }}" aria-hidden="true">
        <svg class="{{ $markIconClasses }}" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 3L4 7.5V16.5L12 21L20 16.5V7.5L12 3Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
            <circle cx="12" cy="12" r="3" fill="currentColor" />
        </svg>
    </span>
    <span class="flex flex-col">
        <span class="font-headline text-on-surface {{ $nameClasses }}">{{ $brandName }}</span>
        <span class="font-mono text-mono-sm text-on-surface-variant">{{ $brandHost }}</span>
    </span>
</a>
