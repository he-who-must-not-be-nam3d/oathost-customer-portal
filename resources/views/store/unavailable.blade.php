<x-layouts::portal title="Store unavailable">
    <x-ui.page-header title="The WHMCS store is temporarily unavailable" description="Product information could not be refreshed. Please try again later." />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('store.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Return to the store</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
