<div class="flex flex-wrap items-center justify-between gap-4 rounded-md border border-outline-variant bg-surface-container-low p-4">
    <x-ui.button type="button" wire:click="increment" icon="sync">Test Livewire</x-ui.button>

    <p class="text-body-md text-on-surface-variant">
        Successful Livewire round trips:
        <strong class="font-label text-label-lg tabular-nums text-on-surface">{{ $count }}</strong>
    </p>
</div>
