<x-layouts::portal title="Cart unavailable">
    <x-ui.page-header
        title="Cart unavailable"
        description="Your cart could not be prepared right now. Please try again later."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Cart']]"
    />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('store.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Browse hosting plans</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
