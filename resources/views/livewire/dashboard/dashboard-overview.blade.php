@php
    $hostingSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::HOSTING);
    $domainsSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::DOMAINS);
    $invoicesSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::INVOICES);
    $paymentsSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::PAYMENTS);
    $ticketsSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::TICKETS);
    $announcementsSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::ANNOUNCEMENTS);
    $customerSection = $snapshot?->section(\App\Services\Dashboard\DashboardSnapshot::CUSTOMER);
@endphp

<div @if ($polling) wire:poll.3s @endif class="flex flex-col gap-6">
    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($user === null)
        <x-ui.alert tone="danger">We could not load your account. Please sign in again.</x-ui.alert>
    @elseif (! $user->isProvisioned())
        <x-ui.loading.page label="Preparing your portal" />
    @else
        <x-ui.page-header title="Welcome back, {{ $user->name ?: $user->firstname }}" description="Here is an overview of your hosting account.">
            <x-slot:actions>
                <x-ui.button href="{{ route('account.profile') }}" variant="secondary" icon="settings">Account settings</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($snapshot && $presentation && $customerSection)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-ui.stat-card href="{{ route('hosting.index') }}" label="Hosting services" :value="count($presentation['services']['active']) + count($presentation['services']['suspended']) + count($presentation['services']['other'])" icon="devices" tone="tertiary" :loading="$hostingSection?->status === \App\Enums\SectionStatus::Loading" />
                <x-ui.stat-card href="{{ route('domains.index') }}" label="Domains" :value="count($presentation['domains'])" icon="domain" tone="secondary" :loading="$domainsSection?->status === \App\Enums\SectionStatus::Loading" />
                <x-ui.stat-card href="{{ route('billing.invoices.index') }}" label="Outstanding invoices" :value="count($presentation['invoices'])" icon="receipt_long" tone="warning" :loading="$invoicesSection?->status === \App\Enums\SectionStatus::Loading" />
                <x-ui.stat-card href="{{ route('support.tickets.index') }}" label="Support tickets" :value="count($presentation['tickets'])" icon="support_agent" tone="primary" :loading="$ticketsSection?->status === \App\Enums\SectionStatus::Loading" />
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <x-ui.card title="Account summary" class="lg:col-span-2">
                    <x-ui.data-section
                        :status="$customerSection->status"
                        :empty="! $customerSection->hasData()"
                        :error="$customerSection->error"
                        :updated-at="$customerSection->updatedAt"
                        empty-title="Account details unavailable"
                        empty-description="We could not load your account summary."
                        loading-label="Loading account summary"
                    >
                        @if ($presentation['customer'])
                            <x-ui.detail-list>
                                <x-ui.detail-item label="Customer" value-class="">
                                    <span class="block font-label text-title-md text-on-surface">{{ $presentation['customer']['name'] }}</span>
                                    <span class="block text-body-sm text-on-surface-variant">{{ $presentation['customer']['email'] }}</span>
                                </x-ui.detail-item>
                                <x-ui.detail-item label="Account status">
                                    <x-ui.badge :tone="strtolower($presentation['customer']['status']) === 'active' ? 'green' : 'amber'" dot>
                                        {{ $presentation['customer']['status'] }}
                                    </x-ui.badge>
                                </x-ui.detail-item>
                                <x-ui.detail-item label="Billing currency">{{ $presentation['customer']['currency_code'] ?: '—' }}</x-ui.detail-item>
                                <x-ui.detail-item label="Portal email">{{ $user->email }}</x-ui.detail-item>
                            </x-ui.detail-list>
                        @endif
                    </x-ui.data-section>
                </x-ui.card>

                <x-ui.card title="Recent account notifications">
                    @forelse ($presentation['notifications'] as $notification)
                        <article class="rounded border border-outline-variant bg-surface-container-low p-3">
                            <div class="flex items-start justify-between gap-3">
                                <h3 class="font-label text-title-sm text-on-surface">{{ $notification['title'] }}</h3>
                                @if (! $notification['read'])
                                    <x-ui.badge tone="blue">New</x-ui.badge>
                                @endif
                            </div>
                            @if ($notification['message'] !== '')
                                <p class="mt-1 text-body-sm text-on-surface-variant">{{ $notification['message'] }}</p>
                            @endif
                            <p class="mt-2 font-label text-label-sm text-on-surface-variant">{{ $notification['created_label'] }}</p>
                        </article>
                    @empty
                        <x-ui.empty-state title="No account notifications yet." description="Updates about your account will appear here." icon="notifications" />
                    @endforelse
                </x-ui.card>
            </div>

            <x-ui.card title="Hosting services" description="A preview of your active and suspended hosting services.">
                <x-slot:actions>
                    <x-ui.button href="{{ route('hosting.index') }}" variant="ghost" size="sm" icon="arrow_forward" icon-position="right">View all services</x-ui.button>
                </x-slot:actions>
                <x-ui.data-section
                    :status="$hostingSection->status"
                    :empty="! $hostingSection->hasData()"
                    :error="$hostingSection->error"
                    :updated-at="$hostingSection->updatedAt"
                    empty-title="No hosting services yet"
                    empty-description="Your hosting services will appear here after you order."
                    loading-label="Loading hosting services"
                >
                    @if (count($presentation['services']['active']) > 0)
                        <div>
                            <h3 class="flex items-center gap-2 font-label text-title-md text-on-surface">
                                Active services
                                <x-ui.badge tone="green">{{ count($presentation['services']['active']) }}</x-ui.badge>
                            </h3>
                            <ul class="mt-3 grid gap-3 md:grid-cols-2">
                                @foreach ($presentation['services']['active'] as $service)
                                    <li class="rounded border border-outline-variant bg-surface-container-lowest p-4 shadow-card">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <p class="font-label text-title-md text-on-surface">{{ $service['product_name'] }}</p>
                                            <x-ui.badge tone="green" dot>{{ $service['status'] }}</x-ui.badge>
                                        </div>
                                        @if ($service['domain'] !== '')
                                            <p class="mt-1 flex items-center gap-1.5 text-body-sm text-on-surface-variant">
                                                <x-ui.icon name="language" :size="16" />
                                                {{ $service['domain'] }}
                                            </p>
                                        @endif
                                        <x-ui.detail-list gap="compact" class="mt-3 text-body-sm">
                                            <x-ui.detail-item label="Billing cycle" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">{{ $service['billing_cycle'] ?: '—' }}</x-ui.detail-item>
                                            <x-ui.detail-item label="Next due" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">{{ $service['next_due_label'] }}</x-ui.detail-item>
                                            <x-ui.detail-item label="Recurring amount" label-class="text-label-sm" value-class="text-body-sm text-on-surface" value-margin="mt-0.5">{{ $service['recurring_amount'] }}</x-ui.detail-item>
                                        </x-ui.detail-list>
                                        <a href="{{ route('hosting.show', $service['id']) }}" class="mt-3 inline-flex items-center gap-1 font-label text-label-lg text-primary underline-offset-4 hover:underline">Service details <x-ui.icon name="chevron_right" :size="16" /></a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (count($presentation['services']['suspended']) > 0)
                        <div class="mt-6">
                            <h3 class="flex items-center gap-2 font-label text-title-md text-on-surface">
                                Suspended services
                                <x-ui.badge tone="amber">{{ count($presentation['services']['suspended']) }}</x-ui.badge>
                            </h3>
                            <ul class="mt-3 grid gap-3 md:grid-cols-2">
                                @foreach ($presentation['services']['suspended'] as $service)
                                    <li class="rounded border border-warning/30 bg-warning-container/40 p-4">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <p class="font-label text-title-md text-on-surface">{{ $service['product_name'] }}</p>
                                            <x-ui.badge tone="amber" dot>{{ $service['status'] }}</x-ui.badge>
                                        </div>
                                        @if ($service['domain'] !== '')
                                            <p class="mt-1 text-body-sm text-on-surface-variant">{{ $service['domain'] }}</p>
                                        @endif
                                        <p class="mt-3 text-body-sm text-on-surface-variant">Next due {{ $service['next_due_label'] }} &middot; {{ $service['recurring_amount'] }}</p>
                                        <a href="{{ route('hosting.show', $service['id']) }}" class="mt-3 inline-flex items-center gap-1 font-label text-label-lg text-primary underline-offset-4 hover:underline">Service details <x-ui.icon name="chevron_right" :size="16" /></a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if (count($presentation['services']['other']) > 0)
                        <div class="mt-6">
                            <h3 class="flex items-center gap-2 font-label text-title-md text-on-surface">
                                Other services
                                <x-ui.badge>{{ count($presentation['services']['other']) }}</x-ui.badge>
                            </h3>
                            <ul class="mt-3 grid gap-3 md:grid-cols-2">
                                @foreach ($presentation['services']['other'] as $service)
                                    <li class="rounded border border-outline-variant bg-surface-container-low p-4">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <p class="font-label text-title-md text-on-surface">{{ $service['product_name'] }}</p>
                                            <x-ui.badge>{{ $service['status'] }}</x-ui.badge>
                                        </div>
                                        @if ($service['domain'] !== '')
                                            <p class="mt-1 text-body-sm text-on-surface-variant">{{ $service['domain'] }}</p>
                                        @endif
                                        <p class="mt-3 text-body-sm text-on-surface-variant">Next due {{ $service['next_due_label'] }} &middot; {{ $service['recurring_amount'] }}</p>
                                        <a href="{{ route('hosting.show', $service['id']) }}" class="mt-3 inline-flex items-center gap-1 font-label text-label-lg text-primary underline-offset-4 hover:underline">Service details <x-ui.icon name="chevron_right" :size="16" /></a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </x-ui.data-section>
            </x-ui.card>

            <x-ui.card title="Domains" description="Your registered domains and upcoming renewals.">
                <x-slot:actions>
                    <x-ui.button href="{{ route('domains.index') }}" variant="ghost" size="sm" icon="arrow_forward" icon-position="right">View all domains</x-ui.button>
                </x-slot:actions>
                <x-ui.data-section
                    :status="$domainsSection->status"
                    :empty="! $domainsSection->hasData()"
                    :error="$domainsSection->error"
                    :updated-at="$domainsSection->updatedAt"
                    empty-title="No domains yet"
                    empty-description="Your registered domains will appear here."
                    loading-variant="table"
                    :loading-headings="['Domain', 'Status', 'Registrar', 'Expires', 'Next due']"
                    loading-label="Loading domains"
                >
                    <div class="grid gap-6 lg:grid-cols-5">
                        <div class="min-w-0 lg:col-span-3">
                            <h3 class="font-label text-title-md text-on-surface">Registered domains</h3>
                            <x-ui.table class="mt-3">
                                <x-ui.table.head>
                                    <x-ui.table.row>
                                        <x-ui.table.heading>Domain</x-ui.table.heading>
                                        <x-ui.table.heading>Status</x-ui.table.heading>
                                        <x-ui.table.heading>Registrar</x-ui.table.heading>
                                        <x-ui.table.heading>Expires</x-ui.table.heading>
                                        <x-ui.table.heading>Next due</x-ui.table.heading>
                                    </x-ui.table.row>
                                </x-ui.table.head>
                                <x-ui.table.body>
                                    @foreach ($presentation['domains'] as $domain)
                                        <x-ui.table.row>
                                            <x-ui.table.cell nowrap class="font-label"><a href="{{ route('domains.show', $domain['id']) }}" class="text-primary underline-offset-4 hover:underline">{{ $domain['domain_name'] }}</a></x-ui.table.cell>
                                            <x-ui.table.cell nowrap><x-ui.badge :tone="strtolower($domain['status']) === 'active' ? 'green' : 'amber'" dot>{{ $domain['status'] }}</x-ui.badge></x-ui.table.cell>
                                            <x-ui.table.cell nowrap>{{ $domain['registrar'] ?: '—' }}</x-ui.table.cell>
                                            <x-ui.table.cell nowrap>{{ $domain['expiry_label'] }}</x-ui.table.cell>
                                            <x-ui.table.cell nowrap>{{ $domain['next_due_label'] }}</x-ui.table.cell>
                                        </x-ui.table.row>
                                    @endforeach
                                </x-ui.table.body>
                            </x-ui.table>
                        </div>

                        <div class="min-w-0 lg:col-span-2">
                            <h3 class="font-label text-title-md text-on-surface">Upcoming renewals</h3>
                            @forelse ($presentation['upcoming_renewals'] as $renewal)
                                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded border border-outline-variant bg-surface-container-low p-3 text-body-sm">
                                    <div>
                                        <p class="font-label text-title-sm text-on-surface">{{ $renewal['domain_name'] }}</p>
                                        <p class="font-label text-label-sm text-on-surface-variant">Due {{ $renewal['next_due_label'] }}</p>
                                    </div>
                                    <span class="font-label text-title-sm text-on-surface">{{ $renewal['recurring_amount'] }}</span>
                                </div>
                            @empty
                                <p class="mt-3 text-body-sm text-on-surface-variant">No upcoming domain renewals.</p>
                            @endforelse
                        </div>
                    </div>
                </x-ui.data-section>
            </x-ui.card>

            <x-ui.card title="Billing" description="Outstanding invoices and recent payments from your billing account.">
                <x-slot:actions>
                    <x-ui.button href="{{ route('payments.index') }}" variant="ghost" size="sm" icon="arrow_forward" icon-position="right">Payment history and methods</x-ui.button>
                </x-slot:actions>
                <div class="grid gap-6 lg:grid-cols-2">
                    <div class="min-w-0">
                        <h3 class="font-label text-title-md text-on-surface">Outstanding invoices</h3>
                        <x-ui.data-section
                            class="mt-3"
                            :status="$invoicesSection->status"
                            :empty="! $invoicesSection->hasData()"
                            :error="$invoicesSection->error"
                            :updated-at="$invoicesSection->updatedAt"
                            empty-title="No outstanding invoices"
                            empty-description="You are all caught up."
                            loading-variant="table"
                            :loading-headings="['Invoice', 'Status', 'Due', ['label' => 'Total', 'align' => 'right']]"
                            loading-label="Loading outstanding invoices"
                        >
                            <x-ui.table>
                                <x-ui.table.head>
                                    <x-ui.table.row>
                                        <x-ui.table.heading>Invoice</x-ui.table.heading>
                                        <x-ui.table.heading>Status</x-ui.table.heading>
                                        <x-ui.table.heading>Due</x-ui.table.heading>
                                        <x-ui.table.heading align="right">Total</x-ui.table.heading>
                                    </x-ui.table.row>
                                </x-ui.table.head>
                                <x-ui.table.body>
                                    @foreach ($presentation['invoices'] as $invoice)
                                        <x-ui.table.row>
                                            <x-ui.table.cell nowrap>
                                                @if ($invoice['url'])
                                                    <a href="{{ $invoice['url'] }}" class="font-label text-primary underline-offset-4 hover:underline">{{ $invoice['number'] }}</a>
                                                @else
                                                    <span class="font-label">{{ $invoice['number'] }}</span>
                                                @endif
                                                <a href="{{ route('billing.invoices.show', $invoice['id']) }}" class="ml-2 font-label text-label-md text-primary underline-offset-4 hover:underline">Details</a>
                                            </x-ui.table.cell>
                                            <x-ui.table.cell nowrap>
                                                <x-ui.badge :tone="strtolower($invoice['status']) === 'overdue' ? 'red' : 'amber'" dot>{{ $invoice['status'] }}</x-ui.badge>
                                            </x-ui.table.cell>
                                            <x-ui.table.cell nowrap>{{ $invoice['due_date_label'] }}</x-ui.table.cell>
                                            <x-ui.table.cell align="right" nowrap class="font-label">{{ $invoice['total_display'] }}</x-ui.table.cell>
                                        </x-ui.table.row>
                                    @endforeach
                                </x-ui.table.body>
                            </x-ui.table>
                            <p class="mt-3 font-label text-label-sm text-on-surface-variant">Select an invoice to view details, download a copy or review payment options.</p>
                        </x-ui.data-section>
                    </div>

                    <div class="min-w-0">
                        <h3 class="font-label text-title-md text-on-surface">Recent payments</h3>
                        <x-ui.data-section
                            class="mt-3"
                            :status="$paymentsSection->status"
                            :empty="! $paymentsSection->hasData()"
                            :error="$paymentsSection->error"
                            :updated-at="$paymentsSection->updatedAt"
                            empty-title="No recent payments"
                            empty-description="Completed payments will appear here."
                            loading-label="Loading recent payments"
                        >
                            <ul class="space-y-2">
                                @foreach ($presentation['payments'] as $payment)
                                    <li class="rounded border border-outline-variant bg-surface-container-low p-3 text-body-sm">
                                        <div class="flex flex-wrap items-start justify-between gap-2">
                                            <div>
                                                <p class="font-label text-title-sm text-on-surface">{{ $payment['description'] }}</p>
                                                <p class="font-label text-label-sm text-on-surface-variant">
                                                    {{ $payment['date_label'] }}
                                                    @if ($payment['gateway'] !== '')
                                                        &middot; {{ $payment['gateway'] }}
                                                    @endif
                                                </p>
                                            </div>
                                            <span class="font-label text-title-sm text-on-surface">{{ $payment['amount_display'] }}</span>
                                        </div>
                                        @if ($payment['url'])
                                            <a href="{{ $payment['url'] }}" class="mt-2 inline-flex items-center gap-1 font-label text-label-md text-primary underline-offset-4 hover:underline">View invoice <x-ui.icon name="arrow_forward" :size="14" /></a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </x-ui.data-section>
                    </div>
                </div>
            </x-ui.card>

            <div class="grid gap-6 lg:grid-cols-2">
                <x-ui.card title="Support tickets" description="Open support requests linked to your account.">
                    <x-slot:actions>
                        <x-ui.button href="{{ route('support.tickets.index') }}" variant="ghost" size="sm" icon="arrow_forward" icon-position="right">Manage support tickets</x-ui.button>
                    </x-slot:actions>
                    <x-ui.data-section
                        :status="$ticketsSection->status"
                        :empty="! $ticketsSection->hasData()"
                        :error="$ticketsSection->error"
                        :updated-at="$ticketsSection->updatedAt"
                        empty-title="No open support tickets"
                        empty-description="New support requests will appear here."
                        loading-variant="table"
                        :loading-headings="['Ticket', 'Subject', 'Status', 'Priority']"
                        loading-label="Loading support tickets"
                    >
                        <x-ui.table>
                            <x-ui.table.head>
                                <x-ui.table.row>
                                    <x-ui.table.heading>Ticket</x-ui.table.heading>
                                    <x-ui.table.heading>Subject</x-ui.table.heading>
                                    <x-ui.table.heading>Status</x-ui.table.heading>
                                    <x-ui.table.heading>Priority</x-ui.table.heading>
                                </x-ui.table.row>
                            </x-ui.table.head>
                            <x-ui.table.body>
                                @foreach ($presentation['tickets'] as $ticket)
                                    <x-ui.table.row>
                                        <x-ui.table.cell nowrap class="font-label">#{{ $ticket['ticket_number'] }}</x-ui.table.cell>
                                        <x-ui.table.cell class="min-w-56">
                                            <p class="font-label text-title-sm text-on-surface">{{ $ticket['subject'] }}</p>
                                            <p class="font-label text-label-sm text-on-surface-variant">Last reply {{ $ticket['last_reply_label'] }}</p>
                                        </x-ui.table.cell>
                                        <x-ui.table.cell nowrap><x-ui.badge tone="blue" dot>{{ $ticket['status'] }}</x-ui.badge></x-ui.table.cell>
                                        <x-ui.table.cell nowrap>{{ $ticket['priority'] ?: '—' }}</x-ui.table.cell>
                                    </x-ui.table.row>
                                @endforeach
                            </x-ui.table.body>
                        </x-ui.table>
                    </x-ui.data-section>
                </x-ui.card>

                <x-ui.card title="Service announcements" description="Important updates from our team.">
                    <x-ui.data-section
                        :status="$announcementsSection->status"
                        :empty="! $announcementsSection->hasData()"
                        :error="$announcementsSection->error"
                        :updated-at="$announcementsSection->updatedAt"
                        empty-title="No announcements"
                        empty-description="Important updates will appear here."
                        loading-label="Loading announcements"
                    >
                        <div class="space-y-3">
                            @foreach ($presentation['announcements'] as $announcement)
                                <article class="rounded border border-outline-variant bg-surface-container-low p-4">
                                    <h3 class="font-label text-title-md text-on-surface">{{ $announcement['title'] }}</h3>
                                    <p class="font-label text-label-sm text-on-surface-variant">{{ $announcement['published_label'] }}</p>
                                    @if ($announcement['excerpt'] !== '')
                                        <p class="mt-2 whitespace-pre-line text-body-sm text-on-surface-variant">{{ $announcement['excerpt'] }}</p>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </x-ui.data-section>
                </x-ui.card>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach (['Hosting services', 'Domains', 'Outstanding invoices', 'Support tickets'] as $label)
                    <x-ui.stat-card :label="$label" value="" loading />
                @endforeach
            </div>
            <x-ui.card>
                <x-ui.data-section :status="\App\Enums\SectionStatus::Loading" loading-label="Loading dashboard" />
            </x-ui.card>
        @endif
    @endif
</div>
