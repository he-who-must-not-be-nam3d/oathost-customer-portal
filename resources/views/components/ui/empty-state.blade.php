@props([
    'title' => 'Nothing here yet',
    'description' => null,
    'icon' => 'inbox',
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center rounded-md border border-dashed border-outline-variant bg-surface-container-low px-6 py-10 text-center']) }}>
    <span class="mb-3 inline-flex h-11 w-11 items-center justify-center rounded-full bg-surface-container-high text-on-surface-variant">
        <x-ui.icon :name="$icon" :size="22" />
    </span>
    <p class="font-headline text-title-lg text-on-surface">{{ $title }}</p>
    @if ($description)
        <p class="mt-1 max-w-md text-body-sm text-on-surface-variant">{{ $description }}</p>
    @endif
    @isset($actions)
        <div class="mt-4 flex flex-wrap items-center justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>
