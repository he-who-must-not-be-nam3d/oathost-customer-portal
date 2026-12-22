<x-layouts::portal title="Domain unavailable">
    <x-ui.page-header title="Domain details are temporarily unavailable" description="We could not retrieve this domain from WHMCS. Please try again later." />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('domains.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Return to domains</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
