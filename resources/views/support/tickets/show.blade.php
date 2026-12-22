<x-layouts::portal :title="'Ticket '.$details->ticket->ticketNumber">
    <x-ui.page-header
        :title="$details->ticket->subject"
        :description="'Ticket #'.$details->ticket->ticketNumber"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Support tickets', 'url' => route('support.tickets.index')], ['label' => '#'.$details->ticket->ticketNumber]]"
    >
        <x-slot:actions>
            <x-ui.badge :tone="strtolower($details->ticket->status) === 'closed' ? 'slate' : 'blue'" dot>{{ $details->ticket->status }}</x-ui.badge>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <x-ui.card title="Ticket details">
        <x-ui.detail-list class="text-body-sm">
            <x-ui.detail-item label="Department" value-class="text-body-sm text-on-surface">{{ $details->ticket->departmentName ?: ($details->ticket->departmentId ? 'Department #'.$details->ticket->departmentId : '—') }}</x-ui.detail-item>
            <x-ui.detail-item label="Priority" value-class="text-body-sm text-on-surface">{{ $details->ticket->priority ?: '—' }}</x-ui.detail-item>
            <x-ui.detail-item label="Created" value-class="text-body-sm text-on-surface">{{ auth()->user()->formatDateTime($details->ticket->createdAt) }}</x-ui.detail-item>
            <x-ui.detail-item label="Last update" value-class="text-body-sm text-on-surface">{{ auth()->user()->formatDateTime($details->ticket->lastReplyAt) }}</x-ui.detail-item>
        </x-ui.detail-list>
    </x-ui.card>

    <x-ui.card title="Conversation" description="Customer and staff replies from WHMCS. Private staff notes are not shown.">
        @forelse ($details->replies as $reply)
            <article class="mb-4 rounded border p-4 last:mb-0 {{ $reply->isStaff ? 'border-info/30 bg-info-container/40' : 'border-outline-variant bg-surface-container-lowest' }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="font-label text-title-md text-on-surface">{{ $reply->author }} <span class="font-normal text-on-surface-variant">· {{ $reply->isStaff ? 'Support team' : 'You' }}</span></h2>
                        <p class="mt-1 font-label text-label-sm text-on-surface-variant">{{ auth()->user()->formatDateTime($reply->createdAt) }}</p>
                    </div>
                </div>
                <p class="mt-3 whitespace-pre-line break-words text-body-md text-on-surface">{{ $reply->message }}</p>
                @if (count($reply->attachments) > 0)
                    <ul class="mt-3 space-y-1 border-t border-outline-variant pt-3 text-body-sm">
                        @foreach ($reply->attachments as $attachment)
                            <li>
                                <a href="{{ route('support.tickets.attachments.show', [$details->ticket->id, $attachment->relatedId, $attachment->index]) }}" class="inline-flex items-center gap-1.5 font-label text-label-md text-primary underline-offset-4 hover:underline">
                                    <x-ui.icon name="attach_file" :size="16" />
                                    Download {{ $attachment->filename }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <p class="text-body-sm text-on-surface-variant">No conversation messages were returned by WHMCS.</p>
        @endforelse
    </x-ui.card>

    @if (strcasecmp($details->ticket->status, 'Closed') !== 0)
        <x-ui.card title="Reply to this ticket">
            <x-form.error-summary class="mb-4" />
            <form method="POST" action="{{ route('support.tickets.replies.store', $details->ticket->id) }}" enctype="multipart/form-data" class="flex flex-col gap-4">
                @csrf
                <x-form.textarea name="message" label="Message" rows="6" maxlength="20000" required />
                <x-form.file
                    name="attachments[]"
                    label="Attachments (up to 3 files, 2 MB each)"
                    accept=".pdf,.jpg,.jpeg,.png,.gif,.txt,.zip"
                    multiple
                    hint="Allowed formats: PDF, JPG, PNG, GIF, TXT and ZIP."
                    :error="$errors->first('attachments') ?: $errors->first('attachments.*')"
                />
                <x-ui.button type="submit" icon="send" class="w-fit">Send reply</x-ui.button>
            </form>
        </x-ui.card>
    @else
        <x-ui.alert tone="info">This ticket is closed. WHMCS does not accept replies to closed tickets.</x-ui.alert>
    @endif

    @if ($clientAreaUrl)
        <p class="text-body-sm text-on-surface-variant">
            Ticket closure is controlled by WHMCS support department settings.
            <a href="{{ $clientAreaUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-label text-label-md text-primary underline-offset-4 hover:underline">Open WHMCS client area <x-ui.icon name="open_in_new" :size="14" /></a>
            to close it when WHMCS allows.
        </p>
    @endif
</x-layouts::portal>
