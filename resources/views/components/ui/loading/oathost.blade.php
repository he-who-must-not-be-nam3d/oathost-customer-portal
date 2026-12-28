@props([
    'size' => 'md',
    'label' => null,
    'decorative' => false,
    'hole' => 'card',
    'duration' => 2,
])

@php
    $uid = 'oathost-'.substr((string) \Illuminate\Support\Str::uuid(), 0, 8);
    $sizes = [
        'xs' => 'h-5 w-5',
        'sm' => 'h-8 w-8',
        'md' => 'h-12 w-12',
        'lg' => 'h-24 w-24',
        'xl' => 'h-40 w-40',
    ];
    $sizeClasses = $sizes[$size] ?? $sizes['md'];
    $holes = ['card', 'surface', 'surface-low', 'primary', 'error', 'transparent'];
    $holeClasses = in_array($hole, $holes, true) ? 'oathost-loader-hole-'.$hole : 'oathost-loader-hole-card';
    $duration = is_numeric($duration) && (float) $duration > 0 ? (float) $duration : 2;
@endphp

<svg
    data-oathost-loader
    data-oathost-duration="{{ $duration }}"
    viewBox="0 0 1200 1200"
    fill="none"
    xmlns="http://www.w3.org/2000/svg"
    {{ $attributes->merge(['class' => 'block shrink-0 overflow-visible '.$sizeClasses.' '.$holeClasses]) }}
    @if ($decorative || $label === null)
        aria-hidden="true"
    @else
        role="img"
        aria-label="{{ $label }}"
    @endif
>
    <defs>
        <linearGradient id="{{ $uid }}-streak" gradientUnits="userSpaceOnUse" x1="70" y1="0" x2="1130" y2="0">
            <stop offset="0" stop-color="#0057ff" />
            <stop offset="0.5" stop-color="#00d8ff" />
            <stop offset="1" stop-color="#0066ff" />
        </linearGradient>
        <clipPath id="{{ $uid }}-far">
            <rect x="-200" y="-200" width="1600" height="800" />
        </clipPath>
        <clipPath id="{{ $uid }}-near">
            <rect x="-200" y="599.5" width="1600" height="800" />
        </clipPath>
        <mask id="{{ $uid }}-behind" maskUnits="userSpaceOnUse" x="0" y="0" width="1200" height="1200">
            <rect width="1200" height="1200" fill="white" />
            <circle data-oathost-mask-circle cx="600" cy="600" r="300.27" fill="black" />
        </mask>
        <g id="{{ $uid }}-comet">
            <path data-oathost-trail d="" fill="url(#{{ $uid }}-streak)" />
            <path data-oathost-shine d="" fill="white" opacity="0.85" />
            <g data-oathost-head transform="translate(1064.72 623.91) scale(1.02989)">
                <circle r="34" style="fill: var(--oathost-loader-hole, var(--color-surface-container-lowest))" stroke="#0a7cff" stroke-width="30" />
                <circle r="42" fill="none" stroke="#00d8ff" stroke-width="7" />
            </g>
        </g>
    </defs>

    <g data-oathost-comet-layer opacity="0" mask="url(#{{ $uid }}-behind)">
        <g transform="rotate(-24 600 600)">
            <g clip-path="url(#{{ $uid }}-far)">
                <use href="#{{ $uid }}-comet" />
            </g>
        </g>
    </g>

    <g data-oathost-logo transform="translate(600 600) scale(0.80717) translate(-600 -600)">
        <image href="{{ asset('images/oathost-logo.png') }}" x="225" y="228" width="751" height="744" preserveAspectRatio="xMidYMid meet" />
    </g>

    <g data-oathost-comet-layer opacity="0" transform="rotate(-24 600 600)">
        <g clip-path="url(#{{ $uid }}-near)">
            <use href="#{{ $uid }}-comet" />
        </g>
    </g>
</svg>
