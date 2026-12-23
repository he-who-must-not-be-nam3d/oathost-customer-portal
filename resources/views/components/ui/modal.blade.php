@props(['name', 'title' => null, 'maxWidth' => 'max-w-lg'])
@php
    $matchesEvent = '$event.detail === '.json_encode($name).' || $event.detail?.name === '.json_encode($name);
@endphp

<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ({{ $matchesEvent }}) { open = true }"
    x-on:close-modal.window="if ({{ $matchesEvent }}) { open = false }"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-[70] flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    @if ($title) aria-label="{{ $title }}" @endif
>
    <div x-show="open" x-transition.opacity class="fixed inset-0 bg-black/45" aria-hidden="true" x-on:click="open = false"></div>

    <div
        x-show="open"
        x-transition:enter="transition ease-surface-enter duration-150"
        x-transition:enter-start="translate-y-2 scale-[0.98] opacity-0"
        x-transition:enter-end="translate-y-0 scale-100 opacity-100"
        x-transition:leave="transition ease-surface-exit duration-100"
        x-transition:leave-start="translate-y-0 scale-100 opacity-100"
        x-transition:leave-end="translate-y-2 scale-[0.98] opacity-0"
        {{ $attributes->merge(['class' => 'relative z-10 flex max-h-[85vh] w-full flex-col overflow-hidden rounded-md border border-outline-variant bg-surface-container-lowest shadow-overlay '.$maxWidth]) }}
    >
        <header class="flex items-center justify-between gap-3 border-b border-outline-variant px-5 py-4">
            <h2 class="font-headline text-title-lg text-on-surface">{{ $title }}</h2>
            <x-ui.icon-button icon="close" label="Close dialog" variant="ghost" size="sm" x-on:click="open = false" />
        </header>

        <div class="overflow-y-auto px-5 py-4 text-body-md text-on-surface">
            {{ $slot }}
        </div>

        @isset($footer)
            <footer class="flex flex-wrap items-center justify-end gap-2 border-t border-outline-variant bg-surface-container-low px-5 py-3">
                {{ $footer }}
            </footer>
        @endisset
    </div>
</div>
