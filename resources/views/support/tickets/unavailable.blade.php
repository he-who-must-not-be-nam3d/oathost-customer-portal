<x-layouts::portal title="Support unavailable">
    <x-ui.page-header title="Support information is temporarily unavailable" description="We could not retrieve this information from WHMCS. Please try again later." />

    <x-ui.alert tone="warning">
        <x-ui.button href="{{ route('support.tickets.index') }}" variant="secondary" size="sm" icon="arrow_back" class="mt-3">Return to support tickets</x-ui.button>
    </x-ui.alert>
</x-layouts::portal>
