@props([
    'href' => null,
    'size' => 'sm',
    'logo' => null,
    'logoAlt' => null,
])

@php
    $brandName = config('portal.brand.name', 'Oathost');
    $link = $href ?? (auth()->check() ? route('dashboard') : route('login'));
    $logoAlt = $logoAlt ?? $brandName;
    $logoClasses = $size === 'lg' ? 'max-h-16 max-w-72' : 'max-h-12 max-w-60';
    $logoSource = $logo ?: asset('images/oathost-logo-light.png');

    if ($logo && ! str_starts_with($logo, '/') && ! preg_match('/^https?:\/\//i', $logo)) {
        $logoSource = asset($logo);
    }
@endphp

<a
    href="{{ $link }}"
    aria-label="{{ $logoAlt }}"
    {{ $attributes->merge(['class' => 'inline-flex items-center rounded px-2 py-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary']) }}
>
    <img
        src="{{ $logoSource }}"
        alt=""
        aria-hidden="true"
        class="h-auto w-auto object-contain {{ $logoClasses }}"
    >
</a>
