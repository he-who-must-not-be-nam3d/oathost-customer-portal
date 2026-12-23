@props(['title' => null, 'description' => null, 'padding' => 'md'])

@php
    $paddings = [
        'none' => 'p-0',
        'sm' => 'p-4',
        'md' => 'p-5',
    ];
@endphp

<section {{ $attributes->merge(['class' => 'min-w-0 rounded-md border border-outline-variant bg-surface-container-lowest shadow-card '.($paddings[$padding] ?? $paddings['md'])]) }}>
    @if ($title || $description || isset($actions))
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                @if ($title)
                    <h2 class="font-headline text-title-lg text-on-surface">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-1 text-body-sm text-on-surface-variant">{{ $description }}</p>
                @endif
            </div>

            @isset($actions)
                <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</section>
