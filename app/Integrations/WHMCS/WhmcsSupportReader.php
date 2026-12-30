<?php

namespace App\Integrations\WHMCS;

use App\Integrations\WHMCS\DTOs\SupportDepartment;
use App\Integrations\WHMCS\DTOs\SupportTicket;
use App\Integrations\WHMCS\DTOs\SupportTicketDetails;
use App\Integrations\WHMCS\DTOs\TicketAttachmentDownload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

class WhmcsSupportReader
{
    public function __construct(
        private WhmcsApiContract $api,
        private WhmcsResponseMapper $mapper,
    ) {}

    /**
     * @return array<int, SupportTicket>
     */
    public function tickets(int $clientId, int $limit = 50): array
    {
        $this->assertCustomer($clientId);
        $data = $this->api->callOrFail('GetTickets', [
            'clientid' => $clientId,
            'limitnum' => max(1, min($limit, 100)),
        ]);

        if (isset($data['clientid']) && is_numeric($data['clientid']) && (int) $data['clientid'] !== $clientId) {
            throw WhmcsApiException::invalidResponse('GetTickets', 'customer match');
        }

        $this->assertTicketOwners($data, $clientId);

        return $this->mapper->tickets($data);
    }

    /**
     * @return array<int, SupportDepartment>
     */
    public function departments(): array
    {
        $data = $this->api->callOrFail('GetSupportDepartments');
        $departments = $this->mapper->supportDepartments($data);
        $allowedIds = config('whmcs.support_department_ids', []);

        if (! is_array($allowedIds) || $allowedIds === []) {
            return $departments;
        }

        return array_values(array_filter(
            $departments,
            static fn (SupportDepartment $department): bool => in_array($department->id, $allowedIds, true),
        ));
    }

    public function ticket(int $clientId, int $ticketId): ?SupportTicketDetails
    {
        $this->assertCustomer($clientId);

        if ($ticketId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTicket', 'ticket ID');
        }

        $data = $this->api->callOrFail('GetTicket', [
            'ticketid' => $ticketId,
            'repliessort' => 'ASC',
        ]);
        $responseClientId = $data['userid'] ?? null;

        if (is_numeric($responseClientId) && (int) $responseClientId !== $clientId) {
            return null;
        }

        $details = $this->mapper->ticketDetails($data);

        if ($details->ticket->id !== $ticketId) {
            throw WhmcsApiException::invalidResponse('GetTicket', 'ticket ID match');
        }

        return $details->clientId === $clientId ? $details : null;
    }

    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    public function openTicket(
        int $clientId,
        int $departmentId,
        string $subject,
        string $message,
        string $priority,
        array $attachments = [],
    ): int {
        $this->assertCustomer($clientId);
        $departments = $this->departments();

        if (! in_array($departmentId, array_map(static fn (SupportDepartment $department): int => $department->id, $departments), true)) {
            throw WhmcsApiException::invalidResponse('OpenTicket', 'support department');
        }

        $parameters = [
            'clientid' => $clientId,
            'deptid' => $departmentId,
            'subject' => $subject,
            'message' => $message,
            'priority' => $priority,
        ];
        $encodedAttachments = $this->encodedAttachments($attachments);

        if ($encodedAttachments !== null) {
            $parameters['attachments'] = $encodedAttachments;
        }

        $data = $this->api->callOrFail('OpenTicket', $parameters);
        $ticketId = $data['id'] ?? $data['ticketid'] ?? null;

        if (! is_numeric($ticketId) || (int) $ticketId <= 0) {
            throw WhmcsApiException::invalidResponse('OpenTicket', 'ticket ID');
        }

        return (int) $ticketId;
    }

    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    public function reply(int $clientId, int $ticketId, string $message, array $attachments = []): void
    {
        $ticket = $this->ticket($clientId, $ticketId);

        if ($ticket === null) {
            throw WhmcsApiException::invalidResponse('AddTicketReply', 'customer ticket match');
        }

        if (strcasecmp($ticket->ticket->status, 'Closed') === 0) {
            throw WhmcsApiException::invalidResponse('AddTicketReply', 'open ticket');
        }

        $parameters = [
            'clientid' => $clientId,
            'ticketid' => $ticketId,
            'message' => $message,
        ];
        $encodedAttachments = $this->encodedAttachments($attachments);

        if ($encodedAttachments !== null) {
            $parameters['attachments'] = $encodedAttachments;
        }

        $this->api->callOrFail('AddTicketReply', $parameters);
    }

    public function closeTicket(int $clientId, int $ticketId): void
    {
        $ticket = $this->ticket($clientId, $ticketId);

        if ($ticket === null) {
            throw WhmcsApiException::invalidResponse('UpdateTicket', 'customer ticket match');
        }

        if (strcasecmp($ticket->ticket->status, 'Closed') === 0) {
            return;
        }

        $this->api->callOrFail('UpdateTicket', [
            'ticketid' => $ticketId,
            'status' => 'Closed',
        ]);
    }

    public function attachment(int $clientId, int $ticketId, int $replyId, int $index): ?TicketAttachmentDownload
    {
        $ticket = $this->ticket($clientId, $ticketId);

        if ($ticket === null || $replyId < 0 || $index < 0) {
            return null;
        }

        $attachment = null;

        foreach ($ticket->replies as $reply) {
            if ($reply->id !== $replyId) {
                continue;
            }

            foreach ($reply->attachments as $candidate) {
                if ($candidate->index === $index) {
                    $attachment = $candidate;
                    break 2;
                }
            }
        }

        if ($attachment === null) {
            return null;
        }

        $data = $this->api->callOrFail('GetTicketAttachment', [
            'relatedid' => $replyId,
            'type' => 'reply',
            'index' => $index,
        ]);
        $contents = base64_decode((string) ($data['data'] ?? ''), true);

        if ($contents === false || $contents === '' || strlen($contents) > 10 * 1024 * 1024) {
            throw WhmcsApiException::invalidResponse('GetTicketAttachment', 'file data');
        }

        $filename = $this->safeFilename($this->scalar($data['filename'] ?? null) ?: $attachment->filename);
        $contentType = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream';

        return new TicketAttachmentDownload($filename, $contents, $contentType);
    }

    private function assertCustomer(int $clientId): void
    {
        if ($clientId <= 0) {
            throw WhmcsApiException::invalidResponse('GetTickets', 'customer ID');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertTicketOwners(array $data, int $clientId): void
    {
        $tickets = $data['tickets'] ?? null;

        if (! is_array($tickets)) {
            return;
        }

        if (array_key_exists('ticket', $tickets)) {
            $tickets = $tickets['ticket'];
        } elseif (isset($tickets['id'])) {
            $tickets = [$tickets];
        }

        if (! is_array($tickets)) {
            return;
        }

        foreach ($tickets as $ticket) {
            if (is_array($ticket) && is_numeric($ticket['userid'] ?? null) && (int) $ticket['userid'] !== $clientId) {
                throw WhmcsApiException::invalidResponse('GetTickets', 'customer ownership');
            }
        }
    }

    /**
     * @param  array<int, UploadedFile>  $attachments
     */
    private function encodedAttachments(array $attachments): ?string
    {
        if ($attachments === []) {
            return null;
        }

        $files = [];

        foreach ($attachments as $attachment) {
            if (! $attachment instanceof UploadedFile || ! $attachment->isValid() || $attachment->getSize() > 2 * 1024 * 1024) {
                throw new RuntimeException('Invalid support attachment.');
            }

            $contents = file_get_contents($attachment->getRealPath());

            if (! is_string($contents)) {
                throw new RuntimeException('Support attachment could not be read.');
            }

            $files[] = [
                'name' => $this->safeFilename($attachment->getClientOriginalName()),
                'data' => base64_encode($contents),
            ];
        }

        return base64_encode(json_encode($files, JSON_THROW_ON_ERROR));
    }

    private function safeFilename(string $filename): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? '';

        return $filename !== '' && $filename !== '.' && $filename !== '..' ? Str::limit($filename, 120, '') : 'attachment';
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
