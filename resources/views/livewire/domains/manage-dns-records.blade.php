<div class="flex flex-col gap-5">
    @if ($statusMessage)
        <x-ui.alert tone="success">{{ $statusMessage }}</x-ui.alert>
    @endif

    @if ($errorMessage)
        <x-ui.alert tone="warning">{{ $errorMessage }}</x-ui.alert>
    @endif

    @if (! $providerAvailable)
        <x-ui.empty-state
            title="DNS provider not connected"
            description="DNS record changes are disabled until a provider and API credentials are configured. No DNS changes have been submitted."
            icon="dns"
        />
    @else
        <x-ui.table>
            <x-ui.table.head>
                <x-ui.table.row>
                    <x-ui.table.heading>Type</x-ui.table.heading>
                    <x-ui.table.heading>Host</x-ui.table.heading>
                    <x-ui.table.heading>Value</x-ui.table.heading>
                    <x-ui.table.heading>TTL</x-ui.table.heading>
                    <x-ui.table.heading>Priority</x-ui.table.heading>
                    <x-ui.table.heading align="right"><span class="sr-only">Actions</span></x-ui.table.heading>
                </x-ui.table.row>
            </x-ui.table.head>
            <x-ui.table.body>
                @forelse ($records as $record)
                    <x-ui.table.row>
                        <x-ui.table.cell nowrap><x-ui.badge tone="blue">{{ $record['type'] }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.cell nowrap class="font-mono text-mono-md">{{ $record['name'] }}</x-ui.table.cell>
                        <x-ui.table.cell class="min-w-56 max-w-xs break-all font-mono text-mono-md">{{ $record['content'] }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ $record['ttl'] }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ $record['priority'] ?? '—' }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap class="text-right">
                            <x-ui.button type="button" variant="ghost" size="sm" wire:click="editRecord('{{ $record['id'] }}')">Edit</x-ui.button>
                            <x-ui.button type="button" variant="ghost" size="sm" class="text-error hover:bg-error-container" wire:click="confirmDelete('{{ $record['id'] }}')" x-on:click="$dispatch('open-modal', { name: 'delete-dns-record' })">Delete</x-ui.button>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.empty :colspan="6">No DNS records were returned for this domain.</x-ui.table.empty>
                @endforelse
            </x-ui.table.body>
        </x-ui.table>

        <x-ui.card
            :title="$editingRecordId === null ? 'Add DNS record' : 'Edit DNS record'"
            description="Changes are sent directly to the configured DNS provider."
        >
            <x-slot:actions>
                @if ($editingRecordId !== null)
                    <x-ui.button type="button" variant="ghost" size="sm" wire:click="cancelEdit">Cancel edit</x-ui.button>
                @endif
            </x-slot:actions>

            <form wire:submit="saveRecord">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <x-form.select
                        name="type"
                        label="Record type"
                        :options="collect(['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA'])->mapWithKeys(fn ($recordType) => [$recordType => $recordType])->all()"
                        :selected="$type"
                        wire:model.live="type"
                    />
                    <x-form.input name="name" label="Name" type="text" :value="$name" maxlength="253" autocomplete="off" wire:model="name" />
                    <x-form.input name="ttl" label="TTL (seconds)" type="number" :value="$ttl" min="60" max="604800" wire:model="ttl" />
                    <x-form.textarea name="content" label="Value" :value="$content" rows="2" maxlength="4096" class="sm:col-span-2 lg:col-span-2" wire:model="content" />
                    @if (in_array($type, ['MX', 'SRV'], true))
                        <x-form.input name="priority" label="Priority" type="number" :value="$priority" min="0" max="65535" wire:model="priority" />
                    @endif
                </div>

                <x-form.actions align="left" class="mt-5">
                    <x-ui.button type="submit" icon="add" wire:loading.attr="disabled">
                        <span wire:loading.remove>{{ $editingRecordId === null ? 'Add record' : 'Save changes' }}</span>
                        <span wire:loading>Saving&hellip;</span>
                    </x-ui.button>
                </x-form.actions>
            </form>
        </x-ui.card>

        <x-ui.modal name="delete-dns-record" title="Delete DNS record">
            <p>Delete this DNS record? This sends a delete request to the configured DNS provider and cannot be undone from the portal.</p>

            <x-slot:footer>
                <x-ui.button
                    type="button"
                    variant="secondary"
                    x-on:click="$wire.cancelDelete(); $dispatch('close-modal', { name: 'delete-dns-record' })"
                >
                    Cancel
                </x-ui.button>
                <x-ui.button
                    type="button"
                    variant="danger"
                    icon="delete"
                    wire:click="deletePendingRecord"
                    wire:loading.attr="disabled"
                    x-on:click="$dispatch('close-modal', { name: 'delete-dns-record' })"
                >
                    Delete record
                </x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
