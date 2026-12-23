@props([
    'name' => '',
    'size' => 'md',
])

@php
    $words = preg_split('/\s+/', trim((string) preg_replace('/[^\pL\pN\s]+/u', ' ', (string) $name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = collect($words)->take(2)->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
    $initials = $initials !== '' ? $initials : '?';
    $sizes = [
        'sm' => 'h-8 w-8 font-label text-label-sm',
        'md' => 'h-9 w-9 font-label text-label-md',
        'lg' => 'h-12 w-12 font-label text-label-lg',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center justify-center rounded-full bg-primary text-on-primary '.($sizes[$size] ?? $sizes['md'])]) }} aria-hidden="true">{{ $initials }}</span>
