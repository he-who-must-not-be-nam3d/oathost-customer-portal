@props(['title' => null, 'heading' => null, 'description' => null])
<x-layouts::base :title="$title ?? $heading">
    <div class="flex min-h-screen flex-col items-center justify-center gap-6 bg-surface px-4 py-10">
        <div class="flex w-full max-w-md flex-col gap-6">
            <x-portal.brand size="lg" class="self-center" />

            <main id="main-content" class="flex flex-col gap-5 rounded-md border border-outline-variant bg-surface-container-lowest p-6 shadow-card sm:p-8">
                @if ($heading || isset($header))
                    <header class="flex flex-col gap-1">
                        @isset($header)
                            {{ $header }}
                        @else
                            <h1 class="font-headline text-headline-md text-on-surface">{{ $heading }}</h1>
                            @if ($description)
                                <p class="text-body-md text-on-surface-variant">{{ $description }}</p>
                            @endif
                        @endisset
                    </header>
                @endif

                {{ $slot }}
            </main>

            @isset($footer)
                <div class="text-center">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</x-layouts::base>
