<x-layouts::portal :title="'DNS records — '.$domain->domainName">
    <x-ui.page-header
        :title="'DNS records for '.$domain->domainName"
        description="Records are managed through the configured DNS provider and are not stored in WHMCS."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Domains', 'url' => route('domains.index')], ['label' => $domain->domainName, 'url' => route('domains.show', $domain->id)], ['label' => 'DNS records']]"
    />

    <livewire:domains.manage-dns-records :domain-id="$domain->id" />
</x-layouts::portal>
