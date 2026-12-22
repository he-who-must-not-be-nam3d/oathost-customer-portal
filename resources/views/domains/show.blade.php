@php
    $domainStatus = strtolower($domain->status);
    $statusTone = match (true) {
        $domainStatus === 'active' => 'green',
        str_contains($domainStatus, 'expir') => 'amber',
        str_contains($domainStatus, 'pending'), str_contains($domainStatus, 'transfer') => 'blue',
        str_contains($domainStatus, 'suspend'), str_contains($domainStatus, 'redemption'), str_contains($domainStatus, 'fail') => 'red',
        default => 'slate',
    };
    $tabs = [
        'overview' => 'Overview',
        'nameservers' => 'Nameservers',
        'dns' => 'DNS management',
        'security' => 'Security',
        'contacts' => 'Contacts',
        'renewal' => 'Renewal & billing',
        'advanced' => 'Advanced settings',
        'activity' => 'Activity',
    ];
@endphp

<x-layouts::portal :title="$domain->domainName">
    <x-ui.page-header
        :title="$domain->domainName"
        :description="'Domain #'.$domain->id.' · Expires '.auth()->user()->formatDateTime($domain->expiryDate, true)"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Domains', 'url' => route('domains.index')], ['label' => $domain->domainName]]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="$statusTone" dot>{{ $domain->status }}</x-ui.badge>
            <x-ui.button href="{{ route('domains.transfer-out', $domain->id) }}" variant="secondary" icon="sync">Transfer out</x-ui.button>
            @if ($detailsUrl)
                <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" icon="open_in_new">Manage in WHMCS</x-ui.button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <nav class="flex gap-1 overflow-x-auto border-b border-outline-variant pb-2" aria-label="Domain management sections">
        @foreach ($tabs as $tabKey => $tabLabel)
            @php
                $tabUrl = $tabKey === 'dns'
                    ? route('domains.dns', $domain->id)
                    : route('domains.show', ['domain' => $domain->id, 'tab' => $tabKey]);
            @endphp
            <a
                href="{{ $tabUrl }}"
                aria-current="{{ $activeTab === $tabKey ? 'page' : 'false' }}"
                @class([
                    'shrink-0 rounded px-3 py-2 font-label text-label-md transition-colors duration-100 ease-state focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary',
                    'bg-surface-variant text-primary' => $activeTab === $tabKey,
                    'text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface' => $activeTab !== $tabKey,
                ])
            >{{ $tabLabel }}</a>
        @endforeach
    </nav>

    @if ($activeTab === 'overview')
        <div class="grid gap-4 xl:grid-cols-3">
            <div class="flex flex-col gap-4 xl:col-span-2">
                <x-ui.card title="Domain information" description="Registration details returned by WHMCS.">
                    <x-ui.detail-list>
                        <x-ui.detail-item label="Domain name" value-class="font-mono text-mono-md text-on-surface">{{ $domain->domainName }}</x-ui.detail-item>
                        <x-ui.detail-item label="Registration date">{{ auth()->user()->formatDateTime($domain->registrationDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Expiry date">{{ auth()->user()->formatDateTime($domain->expiryDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Next renewal date">{{ auth()->user()->formatDateTime($domain->nextDueDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Registrar">{{ $domain->registrar ?: 'Not provided by WHMCS' }}</x-ui.detail-item>
                        <x-ui.detail-item label="Registration period">Not provided by WHMCS</x-ui.detail-item>
                        <x-ui.detail-item label="Renewal amount">{{ $domain->recurringAmount }}</x-ui.detail-item>
                        <x-ui.detail-item label="Auto-renewal">
                            @if ($domain->autoRenew === null)
                                <span class="text-on-surface-variant">Managed by registrar / not provided</span>
                            @else
                                <x-ui.badge :tone="$domain->autoRenew ? 'green' : 'slate'" dot>{{ $domain->autoRenew ? 'Enabled' : 'Disabled' }}</x-ui.badge>
                            @endif
                        </x-ui.detail-item>
                        <x-ui.detail-item label="Associated hosting service">
                            @if ($hostingService)
                                <a href="{{ route('hosting.show', $hostingService->id) }}" class="text-primary underline-offset-4 hover:underline">{{ $hostingService->productName }}</a>
                            @else
                                <span class="text-on-surface-variant">No matching service returned by WHMCS</span>
                            @endif
                        </x-ui.detail-item>
                    </x-ui.detail-list>
                </x-ui.card>

                <x-ui.card title="Nameservers" description="Current values returned by WHMCS. Changes are handled by your registrar.">
                    @if (count($domain->nameservers) > 0)
                        <ul class="grid gap-2 sm:grid-cols-2">
                            @foreach ($domain->nameservers as $nameserver)
                                <li class="flex min-w-0 items-center gap-2 rounded border border-outline-variant bg-surface-container-low px-3 py-2 font-mono text-mono-md text-on-surface">
                                    <x-ui.icon name="dns" :size="16" class="shrink-0 text-on-surface-variant" />
                                    <span class="break-all">{{ $nameserver }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <x-ui.alert tone="warning">WHMCS did not return nameserver information for this domain.</x-ui.alert>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a href="{{ route('domains.show', ['domain' => $domain->id, 'tab' => 'nameservers']) }}" class="font-label text-label-md text-primary underline-offset-4 hover:underline">Nameserver details</a>
                        @if ($detailsUrl)
                            <a href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" class="font-label text-label-md text-primary underline-offset-4 hover:underline">Change in WHMCS ↗</a>
                        @endif
                    </div>
                </x-ui.card>
            </div>

            <div class="flex flex-col gap-4">
                <x-ui.card title="Security status" description="Registrar-specific controls are not exposed by the current WHMCS domain response.">
                    <x-ui.detail-list gap="compact">
                        <x-ui.detail-item label="Registrar lock"><x-ui.badge tone="slate">Check in WHMCS</x-ui.badge></x-ui.detail-item>
                        <x-ui.detail-item label="Domain privacy"><x-ui.badge tone="slate">Availability varies</x-ui.badge></x-ui.detail-item>
                        <x-ui.detail-item label="EPP / Auth code"><span class="text-on-surface-variant">Never displayed in this portal</span></x-ui.detail-item>
                    </x-ui.detail-list>
                    @if ($detailsUrl)
                        <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" variant="secondary" icon="open_in_new" class="mt-4">Open registrar controls</x-ui.button>
                    @endif
                </x-ui.card>

                <x-ui.card title="Quick actions">
                    <div class="flex flex-col items-start gap-3">
                        <x-ui.button href="{{ route('domains.dns', $domain->id) }}" variant="secondary" icon="dns">Manage DNS records</x-ui.button>
                        <x-ui.button href="{{ route('domains.transfer-out', $domain->id) }}" variant="secondary" icon="sync">Transfer this domain out</x-ui.button>
                        <x-ui.button href="{{ route('billing.invoices.index') }}" variant="ghost" icon="receipt_long">View invoices</x-ui.button>
                    </div>
                </x-ui.card>
            </div>
        </div>
    @elseif ($activeTab === 'nameservers')
        <x-ui.card title="Current nameservers" description="Nameserver values are read-only here; update them through the registrar account linked to WHMCS.">
            @if (count($domain->nameservers) > 0)
                <x-ui.table>
                    <x-ui.table.head>
                        <x-ui.table.row>
                            <x-ui.table.heading>Nameserver</x-ui.table.heading>
                            <x-ui.table.heading>Status</x-ui.table.heading>
                        </x-ui.table.row>
                    </x-ui.table.head>
                    <x-ui.table.body>
                        @foreach ($domain->nameservers as $nameserver)
                            <x-ui.table.row>
                                <x-ui.table.cell class="font-mono text-mono-md">{{ $nameserver }}</x-ui.table.cell>
                                <x-ui.table.cell><span class="text-on-surface-variant">Reported by WHMCS</span></x-ui.table.cell>
                            </x-ui.table.row>
                        @endforeach
                    </x-ui.table.body>
                </x-ui.table>
            @else
                <x-ui.empty-state title="Nameserver details unavailable" description="WHMCS did not return nameserver values for this domain." icon="dns" />
            @endif
            <x-ui.alert tone="info" class="mt-4">Adding, removing, restoring defaults, or saving nameservers is not supported by the current portal integration. Check your registrar’s supported controls and propagation guidance in WHMCS.</x-ui.alert>
            @if ($detailsUrl)
                <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" icon="open_in_new" class="mt-4">Manage nameservers in WHMCS</x-ui.button>
            @endif
        </x-ui.card>
    @elseif ($activeTab === 'security')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Registrar lock" description="A lock helps prevent unauthorized transfers when supported by the registrar and TLD.">
                <p class="text-body-md text-on-surface-variant">Lock state is not returned by WHMCS. This portal cannot safely enable or disable the registrar lock.</p>
                @if ($detailsUrl)
                    <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" variant="secondary" icon="open_in_new" class="mt-4">Check lock status in WHMCS</x-ui.button>
                @endif
            </x-ui.card>
            <x-ui.card title="EPP / authorization code" description="This sensitive code is never revealed or stored by the portal.">
                <p class="text-body-md text-on-surface-variant">Request and securely copy an authorization code only through the registrar or WHMCS flow for this domain. TLD support and transfer rules vary.</p>
                @if ($detailsUrl)
                    <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" variant="secondary" icon="open_in_new" class="mt-4">Request code in WHMCS</x-ui.button>
                @endif
            </x-ui.card>
            <x-ui.card title="Domain privacy / ID protection" description="Availability depends on registrar, TLD and applicable registration rules." class="lg:col-span-2">
                <p class="text-body-md text-on-surface-variant">The current WHMCS response does not include privacy status or controls. Check the registrar account before enabling or disabling protection.</p>
            </x-ui.card>
        </div>
    @elseif ($activeTab === 'contacts')
        <x-ui.card title="Domain contact information" description="Registrant, administrative, technical and billing contacts are registrar-managed data.">
            <x-ui.alert tone="info">Domain-specific contact records are not returned by the current WHMCS integration, so this page does not display or edit them.</x-ui.alert>
            <div class="mt-4 flex flex-wrap gap-2">
                <x-ui.button href="{{ route('account.profile') }}" variant="secondary" icon="person">Review account contact details</x-ui.button>
                @if ($detailsUrl)
                    <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" icon="open_in_new">Review domain contacts in WHMCS</x-ui.button>
                @endif
            </div>
            <p class="mt-3 text-body-sm text-on-surface-variant">Updating your account profile may not update a domain’s registrant contacts. Confirm the registrar’s TLD-specific requirements before submitting changes.</p>
        </x-ui.card>
    @elseif ($activeTab === 'renewal')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Renewal details" description="WHMCS remains authoritative for expiry dates and pricing.">
                <x-ui.detail-list>
                    <x-ui.detail-item label="Expiry date">{{ auth()->user()->formatDateTime($domain->expiryDate, true) }}</x-ui.detail-item>
                    <x-ui.detail-item label="Next renewal date">{{ auth()->user()->formatDateTime($domain->nextDueDate, true) }}</x-ui.detail-item>
                    <x-ui.detail-item label="Renewal price">{{ $domain->recurringAmount }}</x-ui.detail-item>
                    <x-ui.detail-item label="Auto-renewal">
                        @if ($domain->autoRenew === null)
                            Managed in WHMCS or not provided
                        @else
                            {{ $domain->autoRenew ? 'Enabled' : 'Disabled' }}
                        @endif
                    </x-ui.detail-item>
                    <x-ui.detail-item label="Renewal period">Not provided by WHMCS</x-ui.detail-item>
                </x-ui.detail-list>
                @if ($detailsUrl)
                    <x-ui.button href="{{ $detailsUrl }}" target="_blank" rel="noopener noreferrer" icon="open_in_new" class="mt-4">Renew or change auto-renewal in WHMCS</x-ui.button>
                @endif
            </x-ui.card>
            <x-ui.card title="Renewal history and invoices" description="Domain-specific invoice history is not available in the current WHMCS domain response.">
                <p class="text-body-sm text-on-surface-variant">Review invoices in billing. WHMCS confirms renewal requests, invoice totals and final payment state.</p>
                <x-ui.button href="{{ route('billing.invoices.index', ['q' => $domain->domainName]) }}" variant="secondary" icon="receipt_long" class="mt-4">Search invoices for this domain</x-ui.button>
            </x-ui.card>
        </div>
    @elseif ($activeTab === 'advanced')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Child nameservers / glue records" description="Glue record controls are not exposed by the current WHMCS integration.">
                <p class="text-body-sm text-on-surface-variant">Only create or change child nameservers when your registrar and TLD support them. Review hostnames and IP addresses in the registrar account.</p>
            </x-ui.card>
            <x-ui.card title="Domain forwarding" description="Forwarding availability depends on the registrar and TLD.">
                <p class="text-body-sm text-on-surface-variant">The portal has no forwarding provider configured. No forwarding changes have been submitted.</p>
            </x-ui.card>
            <x-ui.card title="Transfer status" description="Transfer progress is shown only when WHMCS sends a domain transfer event." class="lg:col-span-2">
                <p class="text-body-sm text-on-surface-variant">See the Activity tab for transfer events recorded for this domain.</p>
            </x-ui.card>
        </div>
    @elseif ($activeTab === 'activity')
        @if ($activity?->isNotEmpty())
            <x-ui.table>
                <x-ui.table.head>
                    <x-ui.table.row>
                        <x-ui.table.heading>Date</x-ui.table.heading>
                        <x-ui.table.heading>Activity</x-ui.table.heading>
                        <x-ui.table.heading>Description</x-ui.table.heading>
                        <x-ui.table.heading>Status</x-ui.table.heading>
                    </x-ui.table.row>
                </x-ui.table.head>
                <x-ui.table.body>
                    @foreach ($activity as $event)
                        @php
                            $eventLabel = match ($event->event) {
                                'domain.renewed' => 'Renewal recorded',
                                'domain.transfer_completed' => 'Transfer completed',
                                default => 'Domain updated',
                            };
                            $eventTone = match ($event->status) {
                                'processed' => 'green',
                                'failed' => 'red',
                                default => 'amber',
                            };
                        @endphp
                        <x-ui.table.row>
                            <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($event->occurred_at, true) }}</x-ui.table.cell>
                            <x-ui.table.cell>{{ $eventLabel }}</x-ui.table.cell>
                            <x-ui.table.cell class="text-on-surface-variant">{{ $eventLabel }} event received from WHMCS.</x-ui.table.cell>
                            <x-ui.table.cell><x-ui.badge :tone="$eventTone" dot>{{ ucfirst($event->status) }}</x-ui.badge></x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table.body>
            </x-ui.table>
            <x-ui.pagination :paginator="$activity" />
        @else
            <x-ui.empty-state title="No domain activity received" description="Nameserver, DNS, contact and transfer changes appear here only when the registrar or WHMCS reports them. No activity records are currently available for this domain." icon="schedule" />
        @endif
    @endif
</x-layouts::portal>
