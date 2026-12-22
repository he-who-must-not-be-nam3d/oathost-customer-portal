<x-layouts::portal title="Service unavailable">
    <x-ui.page-header title="Service details are temporarily unavailable" description="We could not retrieve this service from WHMCS. Please try again later." />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('hosting.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Return to hosting services</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
