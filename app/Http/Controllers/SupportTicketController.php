<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\DTOs\SupportDepartment;
use App\Integrations\WHMCS\WhmcsSupportReader;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SupportTicketController extends Controller
{
    public function __construct(
        private WhmcsSupportReader $support,
    ) {}

    public function index(): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $tickets = $this->support->tickets($user->whmcs_customer_id);
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer support tickets could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $tickets = [];
            $loadError = true;
        }

        return view('support.tickets.index', compact('tickets', 'loadError'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $departments = $this->support->departments();
            $loadError = false;
        } catch (Throwable $exception) {
            Log::warning('Customer support departments could not be loaded.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            $departments = [];
            $loadError = true;
        }

        return view('support.tickets.create', [
            'departments' => $departments,
            'loadError' => $loadError,
            'prefillSubject' => mb_substr(trim((string) $request->query('subject', '')), 0, 200),
            'prefillMessage' => mb_substr(trim((string) $request->query('message', '')), 0, 20000),
        ]);
    }

    public function store(Request $request): View|RedirectResponse|HttpResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $departments = $this->support->departments();
        } catch (Throwable $exception) {
            Log::warning('Support department ownership could not be verified.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return response()->view('support.tickets.unavailable', status: 503);
        }

        $departmentIds = array_map(static fn (SupportDepartment $department): int => $department->id, $departments);
        $validated = $request->validate([
            'department_id' => ['required', 'integer', Rule::in($departmentIds)],
            'subject' => ['required', 'string', 'min:4', 'max:200'],
            'priority' => ['required', Rule::in(['Low', 'Medium', 'High'])],
            'message' => ['required', 'string', 'min:10', 'max:20000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:2048', 'mimes:pdf,jpg,jpeg,png,gif,txt,zip', 'extensions:pdf,jpg,jpeg,png,gif,txt,zip'],
        ]);

        try {
            $ticketId = $this->support->openTicket(
                clientId: $user->whmcs_customer_id,
                departmentId: (int) $validated['department_id'],
                subject: trim($validated['subject']),
                message: trim($validated['message']),
                priority: $validated['priority'],
                attachments: array_values($request->file('attachments', [])),
            );
        } catch (Throwable $exception) {
            Log::warning('Customer support ticket could not be opened.', [
                'user_id' => $user->getKey(),
                'department_id' => (int) $validated['department_id'],
                'exception' => $exception::class,
            ]);

            return back()->withInput()->withErrors([
                'ticket' => 'The support request could not be sent. Please try again later.',
            ]);
        }

        return redirect()->route('support.tickets.show', $ticketId)->with('status', 'Your support ticket was created.');
    }

    public function show(int $ticket): View|RedirectResponse|HttpResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $details = $this->support->ticket($user->whmcs_customer_id, $ticket);
        } catch (Throwable $exception) {
            Log::warning('Customer support ticket details could not be loaded.', [
                'user_id' => $user->getKey(),
                'ticket_id' => $ticket,
                'exception' => $exception::class,
            ]);

            return response()->view('support.tickets.unavailable', status: 503);
        }

        abort_if($details === null, 404);

        return view('support.tickets.show', [
            'details' => $details,
        ]);
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        $validated = $request->validate([
            'message' => ['required', 'string', 'min:2', 'max:20000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:2048', 'mimes:pdf,jpg,jpeg,png,gif,txt,zip', 'extensions:pdf,jpg,jpeg,png,gif,txt,zip'],
        ]);

        try {
            $this->support->reply(
                clientId: $user->whmcs_customer_id,
                ticketId: $ticket,
                message: trim($validated['message']),
                attachments: array_values($request->file('attachments', [])),
            );
        } catch (Throwable $exception) {
            Log::warning('Customer support reply could not be sent.', [
                'user_id' => $user->getKey(),
                'ticket_id' => $ticket,
                'exception' => $exception::class,
            ]);

            return back()->withInput()->withErrors([
                'reply' => 'The reply could not be sent. The ticket may be closed; please try again or contact support.',
            ]);
        }

        return redirect()->route('support.tickets.show', $ticket)->with('status', 'Your reply was added.');
    }

    public function closeTicket(int $ticket): RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $this->support->closeTicket($user->whmcs_customer_id, $ticket);
        } catch (Throwable $exception) {
            Log::warning('Customer support ticket could not be closed.', [
                'user_id' => $user->getKey(),
                'ticket_id' => $ticket,
                'exception' => $exception::class,
            ]);

            return back()->withErrors([
                'ticket' => 'The ticket could not be closed right now. Please try again later or contact support.',
            ]);
        }

        return redirect()->route('support.tickets.show', $ticket)->with('status', 'The ticket was closed.');
    }

    public function attachment(int $ticket, int $reply, int $index): StreamedResponse|RedirectResponse
    {
        $user = $this->provisionedUser();

        if ($user instanceof RedirectResponse) {
            return $user;
        }

        try {
            $attachment = $this->support->attachment($user->whmcs_customer_id, $ticket, $reply, $index);
        } catch (Throwable $exception) {
            Log::warning('Customer support attachment could not be loaded.', [
                'user_id' => $user->getKey(),
                'ticket_id' => $ticket,
                'reply_id' => $reply,
                'exception' => $exception::class,
            ]);

            abort(503);
        }

        abort_if($attachment === null, 404);

        return response()->streamDownload(
            static function () use ($attachment): void {
                echo $attachment->contents;
            },
            $attachment->filename,
            ['Content-Type' => $attachment->contentType, 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    private function provisionedUser(): User|RedirectResponse
    {
        $user = request()->user();

        if (! $user instanceof User || ! $user->isProvisioned() || $user->whmcs_customer_id === null || $user->whmcs_customer_id <= 0) {
            return redirect()->route('dashboard');
        }

        return $user;
    }
}
