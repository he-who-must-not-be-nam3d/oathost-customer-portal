@props(['title', 'description' => null, 'breadcrumbs' => []])

<header {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}>
    @if ($breadcrumbs !== [])
        <x-ui.breadcrumbs :items="$breadcrumbs" />
    @endif

    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div class="min-w-0">
            <h1 class="font-headline text-headline-lg text-on-surface sm:text-display-lg-mobile">{{ $title }}</h1>
            @if ($description)
                <p class="mt-1 max-w-2xl text-body-md text-on-surface-variant">{{ $description }}</p>
            @endif
        </div>

        @isset($actions)
            <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>
</header>
