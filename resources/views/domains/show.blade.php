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
    $supportUrl = static fn (string $subject, string $message): string => route('support.tickets.create', [
        'subject' => $subject,
        'message' => $message,
    ]);
    $securityMessage = "Hello,\n\nPlease help me with security settings for my domain ".$domain->domainName.".\n\nRequest:\n";
    $contactMessage = "Hello,\n\nI would like to update the domain contact details for ".$domain->domainName.".\n\nRequested changes:\n";
    $lockMessage = "Hello,\n\nPlease help me check or change the registrar lock for ".$domain->domainName.".\n\nRequest:\n";
    $lockUrl = $supportUrl('Registrar lock request: '.$domain->domainName, $lockMessage);
    $glueUrl = $supportUrl('Glue record request: '.$domain->domainName, $securityMessage);
    $forwardingUrl = $supportUrl('Domain forwarding request: '.$domain->domainName, $securityMessage);
    $nameserverValues = array_pad($domain->nameservers, 5, '');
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
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success" class="mb-5">{{ session('status') }}</x-ui.alert>
    @endif

    <x-form.error-summary class="mb-5" />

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
                <x-ui.card title="Domain information" description="Registration details for this domain.">
                    <x-ui.detail-list>
                        <x-ui.detail-item label="Domain name" value-class="font-mono text-mono-md text-on-surface">{{ $domain->domainName }}</x-ui.detail-item>
                        <x-ui.detail-item label="Registration date">{{ auth()->user()->formatDateTime($domain->registrationDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Expiry date">{{ auth()->user()->formatDateTime($domain->expiryDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Next renewal date">{{ auth()->user()->formatDateTime($domain->nextDueDate, true) }}</x-ui.detail-item>
                        <x-ui.detail-item label="Registrar">{{ $domain->registrar ?: 'Not provided' }}</x-ui.detail-item>
                        <x-ui.detail-item label="Registration period">Not provided</x-ui.detail-item>
                        <x-ui.detail-item label="Renewal amount">{{ $domain->recurringAmount }}</x-ui.detail-item>
                        <x-ui.detail-item label="Auto-renewal">
                            @if ($domain->autoRenew === null)
                                <span class="text-on-surface-variant">Managed automatically</span>
                            @else
                                <x-ui.badge :tone="$domain->autoRenew ? 'green' : 'slate'" dot>{{ $domain->autoRenew ? 'Enabled' : 'Disabled' }}</x-ui.badge>
                            @endif
                        </x-ui.detail-item>
                        <x-ui.detail-item label="Associated hosting service">
                            @if ($hostingService)
                                <a href="{{ route('hosting.show', $hostingService->id) }}" class="text-primary underline-offset-4 hover:underline">{{ $hostingService->productName }}</a>
                            @else
                                <span class="text-on-surface-variant">No matching hosting service</span>
                            @endif
                        </x-ui.detail-item>
                    </x-ui.detail-list>
                </x-ui.card>

                <x-ui.card title="Nameservers" description="Nameserver values for this domain.">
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
                        <x-ui.alert tone="warning">No nameserver information is recorded for this domain.</x-ui.alert>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        <a href="{{ route('domains.show', ['domain' => $domain->id, 'tab' => 'nameservers']) }}" class="font-label text-label-md text-primary underline-offset-4 hover:underline">Update nameservers</a>
                    </div>
                </x-ui.card>
            </div>

            <div class="flex flex-col gap-4">
                <x-ui.card title="Security status" description="Some registrar controls are handled with help from our support team.">
                    <x-ui.detail-list gap="compact">
                        <x-ui.detail-item label="Registrar lock"><x-ui.badge tone="slate">Contact support</x-ui.badge></x-ui.detail-item>
                        <x-ui.detail-item label="Domain privacy"><x-ui.badge tone="slate">Availability varies</x-ui.badge></x-ui.detail-item>
                        <x-ui.detail-item label="EPP / Auth code"><span class="text-on-surface-variant">Never displayed in this portal</span></x-ui.detail-item>
                    </x-ui.detail-list>
                    <x-ui.button :href="$supportUrl('Domain security request: '.$domain->domainName, $securityMessage)" variant="secondary" icon="shield" class="mt-4">Request security help</x-ui.button>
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
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Update nameservers" description="Enter at least two nameservers. Fill optional nameservers in order without leaving gaps.">
                <form method="POST" action="{{ route('domains.nameservers.update', $domain->id) }}" class="flex flex-col gap-4">
                    @csrf
                    @foreach ($nameserverValues as $index => $nameserver)
                        <x-form.input
                            :name="'ns'.($index + 1)"
                            :label="'Nameserver '.($index + 1).($index >= 2 ? ' (optional)' : '')"
                            type="text"
                            :value="$nameserver"
                            maxlength="253"
                            autocomplete="off"
                            placeholder="ns1.example.com"
                            :required="$index < 2"
                        />
                    @endforeach
                    <x-ui.button type="submit" icon="check_circle" class="w-fit">Save nameservers</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card title="Current nameservers" description="Changes can take time to propagate across DNS resolvers.">
                @if (count($domain->nameservers) > 0)
                    <ul class="grid gap-2">
                        @foreach ($domain->nameservers as $nameserver)
                            <li class="flex min-w-0 items-center gap-2 rounded border border-outline-variant bg-surface-container-low px-3 py-2 font-mono text-mono-md text-on-surface">
                                <x-ui.icon name="dns" :size="16" class="shrink-0 text-on-surface-variant" />
                                <span class="break-all">{{ $nameserver }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-ui.empty-state title="No nameservers recorded" description="No nameserver values are currently recorded for this domain." icon="dns" />
                @endif
                <p class="mt-4 text-body-sm text-on-surface-variant">If you are unsure which nameservers to use, contact support before saving changes.</p>
            </x-ui.card>
        </div>
    @elseif ($activeTab === 'security')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Registrar lock" description="A lock helps prevent unauthorized transfers when supported by the registrar and TLD.">
                <p class="text-body-md text-on-surface-variant">Registrar lock status is not shown in the portal. Contact support to check or change the lock for this domain.</p>
                <x-ui.button :href="$lockUrl" variant="secondary" icon="lock" class="mt-4">Request lock help</x-ui.button>
            </x-ui.card>
            <x-ui.card title="EPP / authorization code" description="This sensitive code is never revealed or stored by the portal.">
                <p class="text-body-md text-on-surface-variant">For your security, authorization codes are never shown here. Contact support if you need help with a domain transfer; TLD rules vary.</p>
                <x-ui.button :href="$supportUrl('Transfer authorization request: '.$domain->domainName, $securityMessage)" variant="secondary" icon="key" class="mt-4">Request transfer help</x-ui.button>
            </x-ui.card>
            <x-ui.card title="Domain privacy / ID protection" description="Availability depends on registrar, TLD and applicable registration rules." class="lg:col-span-2">
                <p class="text-body-md text-on-surface-variant">Privacy or ID protection availability is not shown in the portal. Contact support to check availability or change protection for this domain.</p>
                <x-ui.button :href="$supportUrl('Domain privacy request: '.$domain->domainName, $securityMessage)" variant="secondary" icon="shield" class="mt-4">Ask about privacy protection</x-ui.button>
            </x-ui.card>
        </div>
    @elseif ($activeTab === 'contacts')
        <x-ui.card title="Domain contact information" description="Registrant, administrative, technical and billing contacts are handled by our support team.">
            <x-ui.alert tone="info">Domain-specific contact records are not displayed or edited in the portal.</x-ui.alert>
            <div class="mt-4 flex flex-wrap gap-2">
                <x-ui.button href="{{ route('account.profile') }}" variant="secondary" icon="person">Review account contact details</x-ui.button>
                <x-ui.button :href="$supportUrl('Domain contact update: '.$domain->domainName, $contactMessage)" icon="mail">Request a domain contact change</x-ui.button>
            </div>
            <p class="mt-3 text-body-sm text-on-surface-variant">Updating your account profile may not update a domain’s registrant contacts. Contact support to confirm what your domain extension requires.</p>
        </x-ui.card>
    @elseif ($activeTab === 'renewal')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Renewal details" description="Expiry dates and renewal pricing for this domain.">
                <x-ui.detail-list>
                    <x-ui.detail-item label="Expiry date">{{ auth()->user()->formatDateTime($domain->expiryDate, true) }}</x-ui.detail-item>
                    <x-ui.detail-item label="Next renewal date">{{ auth()->user()->formatDateTime($domain->nextDueDate, true) }}</x-ui.detail-item>
                    <x-ui.detail-item label="Renewal price">{{ $domain->recurringAmount }}</x-ui.detail-item>
                    <x-ui.detail-item label="Renewal period">Not provided</x-ui.detail-item>
                </x-ui.detail-list>

                <form method="POST" action="{{ route('domains.renewal.update', $domain->id) }}" class="mt-5 flex flex-col gap-4">
                    @csrf
                    <x-form.select
                        name="auto_renew"
                        label="Auto-renewal"
                        :options="['1' => 'Enabled', '0' => 'Disabled']"
                        :selected="$domain->autoRenew === false ? '0' : '1'"
                        hint="Auto-renewal is requested before the next renewal date. Renewal charges appear on an invoice."
                        required
                    />
                    <x-ui.button type="submit" icon="check_circle" class="w-fit">Save renewal setting</x-ui.button>
                </form>
            </x-ui.card>
            <x-ui.card title="Renewal history and invoices" description="Search your invoices for charges related to this domain.">
                <p class="text-body-sm text-on-surface-variant">Renewal charges appear on invoices in billing. Invoice totals and payment state are confirmed after a renewal is processed.</p>
                <x-ui.button href="{{ route('billing.invoices.index', ['q' => $domain->domainName]) }}" variant="secondary" icon="receipt_long" class="mt-4">Search invoices for this domain</x-ui.button>
            </x-ui.card>
        </div>
    @elseif ($activeTab === 'advanced')
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="Child nameservers / glue records" description="Glue record controls are not available in the portal.">
                <p class="text-body-sm text-on-surface-variant">Only create or change child nameservers when your registrar and TLD support them. Contact support to review hostnames and IP addresses.</p>
                <x-ui.button :href="$glueUrl" variant="secondary" icon="dns" class="mt-4">Contact support</x-ui.button>
            </x-ui.card>
            <x-ui.card title="Domain forwarding" description="Forwarding availability depends on the registrar and TLD.">
                <p class="text-body-sm text-on-surface-variant">The portal has no forwarding provider configured. No forwarding changes have been submitted. Contact support to ask about forwarding options.</p>
                <x-ui.button :href="$forwardingUrl" variant="secondary" icon="arrow_forward" class="mt-4">Ask about forwarding</x-ui.button>
            </x-ui.card>
            <x-ui.card title="Transfer status" description="Transfer progress is shown when a transfer event is recorded for this domain." class="lg:col-span-2">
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
                            <x-ui.table.cell class="text-on-surface-variant">Domain event recorded.</x-ui.table.cell>
                            <x-ui.table.cell><x-ui.badge :tone="$eventTone" dot>{{ ucfirst($event->status) }}</x-ui.badge></x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table.body>
            </x-ui.table>
            <x-ui.pagination :paginator="$activity" />
        @else
            <x-ui.empty-state title="No domain activity received" description="Nameserver, DNS, contact and transfer changes appear here when the registrar reports them. No activity records are currently available for this domain." icon="schedule" />
        @endif
    @endif
</x-layouts::portal>
