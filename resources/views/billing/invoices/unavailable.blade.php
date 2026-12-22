<x-layouts::portal title="Invoice unavailable">
    <x-ui.page-header title="Invoice temporarily unavailable" description="We could not retrieve this invoice. Please try again later." />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('billing.invoices.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Return to invoices</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
