<x-layouts::portal title="Checkout">
    <x-ui.page-header
        title="Checkout unavailable"
        description="Checkout could not be prepared right now. Please try again later."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Cart', 'url' => route('cart.index')], ['label' => 'Checkout']]"
    />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('cart.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Return to cart</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
