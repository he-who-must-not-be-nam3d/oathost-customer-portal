@props([
    'status',
    'empty' => false,
    'error' => null,
    'updatedAt' => null,
    'emptyTitle' => 'Nothing here yet',
    'emptyDescription' => null,
    'loadingLabel' => 'Loading',
    'loadingVariant' => 'card',
    'loadingHeadings' => [],
])

@if ($status === \App\Enums\SectionStatus::Loading)
    @if ($loadingVariant === 'table')
        <x-ui.loading.table :headings="$loadingHeadings" :label="$loadingLabel" />
    @else
        <div class="relative min-h-40 rounded-md bg-surface-container-low">
            <x-ui.loading.overlay class="rounded-md" size="md" :label="$loadingLabel" />
        </div>
    @endif
@elseif ($empty)
    @if ($status === \App\Enums\SectionStatus::Error)
        <x-ui.alert tone="danger">
            <p>{{ $error ?? 'We could not load this information right now.' }}</p>
            <x-ui.loading.button variant="secondary" size="sm" icon="refresh" wire:click="retryRefresh" loading-target="retryRefresh" loading-label="Retrying…" class="mt-3">Try again</x-ui.loading.button>
        </x-ui.alert>
    @else
        <x-ui.empty-state :title="$emptyTitle" :description="$emptyDescription" />
    @endif
@else
    @if ($error)
        <x-ui.alert tone="warning" class="mb-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p>{{ $error }}</p>
                <x-ui.loading.button variant="secondary" size="sm" icon="refresh" wire:click="retryRefresh" loading-target="retryRefresh" loading-label="Retrying…">Try again</x-ui.loading.button>
            </div>
        </x-ui.alert>
    @endif

    {{ $slot }}
@endif
