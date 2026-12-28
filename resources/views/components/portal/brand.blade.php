@props([
    'href' => null,
    'size' => 'sm',
    'logo' => null,
    'imageOnly' => false,
    'logoAlt' => null,
])
@php
    $brandName = config('portal.brand.name', 'Oathost');
    $brandHost = config('portal.brand.host', 'my.oathost.com');
    $link = $href ?? (auth()->check() ? route('dashboard') : route('login'));
    $isLarge = $size === 'lg';
    $markClasses = $isLarge ? 'h-10 w-10' : 'h-9 w-9';
    $nameClasses = $isLarge ? 'text-headline-sm' : 'text-title-lg';
    $logoSource = $logo ?: asset('images/oathost-logo.png');
    $imageLogoClasses = $isLarge ? 'max-h-12 max-w-60' : 'max-h-9 max-w-44';
    $logoAlt = $logoAlt ?? $brandName;

    if ($logo && ! str_starts_with($logo, '/') && ! preg_match('/^https?:\/\//i', $logo)) {
        $logoSource = asset($logo);
    }
@endphp

<a
    href="{{ $link }}"
    @if ($imageOnly) aria-label="{{ $logoAlt }}" @endif
    {{ $attributes->merge(['class' => 'inline-flex items-center gap-3 rounded px-2 py-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary']) }}
>
    @if ($imageOnly)
        <img
            src="{{ $logoSource }}"
            alt="{{ $logoAlt }}"
            class="block h-auto w-auto object-contain {{ $imageLogoClasses }}"
        >
    @else
        <img
            src="{{ $logoSource }}"
            alt=""
            width="751"
            height="744"
            class="shrink-0 object-contain {{ $markClasses }}"
            aria-hidden="true"
        >
        <span class="flex flex-col">
            <span class="font-headline text-on-surface {{ $nameClasses }}">{{ $brandName }}</span>
            <span class="font-mono text-mono-sm text-on-surface-variant">{{ $brandHost }}</span>
        </span>
    @endif
</a>
