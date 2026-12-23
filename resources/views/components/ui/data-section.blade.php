@props([
    'status',
    'empty' => false,
    'error' => null,
    'updatedAt' => null,
    'emptyTitle' => 'Nothing here yet',
    'emptyDescription' => null,
])

@if ($status === \App\Enums\SectionStatus::Loading)
    <div role="status" aria-live="polite" class="space-y-3 rounded-md border border-outline-variant bg-surface-container-lowest p-5">
        <p class="text-body-sm text-on-surface-variant">Loading&hellip;</p>
        <x-ui.skeleton class="h-4 w-2/3" />
        <x-ui.skeleton class="h-4 w-1/2" />
    </div>
@elseif ($status === \App\Enums\SectionStatus::Error && $empty)
    <x-ui.alert tone="danger">
        <p>{{ $error ?? 'We could not load this information right now.' }}</p>
        <x-ui.button variant="secondary" size="sm" icon="refresh" wire:click="retryRefresh" class="mt-3">Try again</x-ui.button>
    </x-ui.alert>
@else
    @if ($status === \App\Enums\SectionStatus::Stale || $status === \App\Enums\SectionStatus::Error)
        <x-ui.alert tone="warning" class="mb-4">
            <p>
                Showing saved information
                @if ($updatedAt)
                    from {{ $updatedAt->diffForHumans() }}
                @endif
            </p>
            @if ($error)
                <p class="mt-1">{{ $error }}</p>
                <x-ui.button variant="secondary" size="sm" icon="refresh" wire:click="retryRefresh" class="mt-2">Try again</x-ui.button>
            @endif
        </x-ui.alert>
    @endif

    @if ($empty)
        <x-ui.empty-state :title="$emptyTitle" :description="$emptyDescription" />
    @else
        {{ $slot }}
    @endif
@endif
