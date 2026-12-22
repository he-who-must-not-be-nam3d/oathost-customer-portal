<x-layouts::portal title="Support tickets">
    <x-ui.page-header
        title="Support tickets"
        description="Your support conversations are managed in WHMCS."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Support tickets']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('support.tickets.create') }}" icon="add">Open a ticket</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($loadError)
        <x-ui.alert tone="danger">Your ticket list is temporarily unavailable. Please try again later.</x-ui.alert>
    @elseif (count($tickets) === 0)
        <x-ui.empty-state title="No support tickets" description="You do not have any tickets in WHMCS yet." icon="support_agent" />
    @else
        <x-ui.table>
            <x-ui.table.head>
                <x-ui.table.row>
                    <x-ui.table.heading>Ticket</x-ui.table.heading>
                    <x-ui.table.heading>Subject</x-ui.table.heading>
                    <x-ui.table.heading>Department</x-ui.table.heading>
                    <x-ui.table.heading>Priority</x-ui.table.heading>
                    <x-ui.table.heading>Status</x-ui.table.heading>
                    <x-ui.table.heading>Last update</x-ui.table.heading>
                </x-ui.table.row>
            </x-ui.table.head>
            <x-ui.table.body>
                @foreach ($tickets as $ticket)
                    <x-ui.table.row>
                        <x-ui.table.cell nowrap class="font-label"><a href="{{ route('support.tickets.show', $ticket->id) }}" class="text-primary underline-offset-4 hover:underline">#{{ $ticket->ticketNumber }}</a></x-ui.table.cell>
                        <x-ui.table.cell class="min-w-56">{{ $ticket->subject }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ $ticket->departmentName ?: ($ticket->departmentId ? 'Department #'.$ticket->departmentId : '—') }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ $ticket->priority ?: '—' }}</x-ui.table.cell>
                        <x-ui.table.cell nowrap><x-ui.badge :tone="strtolower($ticket->status) === 'closed' ? 'slate' : 'blue'" dot>{{ $ticket->status }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.cell nowrap>{{ auth()->user()->formatDateTime($ticket->lastReplyAt) }}</x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table.body>
        </x-ui.table>
    @endif
</x-layouts::portal>
