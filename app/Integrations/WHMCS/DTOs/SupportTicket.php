<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class SupportTicket
{
    public function __construct(
        public int $id,
        public string $ticketNumber,
        public string $subject,
        public string $status,
        public string $priority,
        public ?int $departmentId,
        public ?CarbonImmutable $lastReplyAt,
        public string $departmentName = '',
        public ?CarbonImmutable $createdAt = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'ticket_number' => $this->ticketNumber,
            'subject' => $this->subject,
            'status' => $this->status,
            'priority' => $this->priority,
            'department_id' => $this->departmentId,
            'last_reply_at' => $this->lastReplyAt?->toIso8601String(),
            'department_name' => $this->departmentName,
            'created_at' => $this->createdAt?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            ticketNumber: (string) $data['ticket_number'],
            subject: (string) $data['subject'],
            status: (string) $data['status'],
            priority: (string) $data['priority'],
            departmentId: isset($data['department_id']) ? (int) $data['department_id'] : null,
            lastReplyAt: isset($data['last_reply_at']) ? CarbonImmutable::parse((string) $data['last_reply_at']) : null,
            departmentName: (string) ($data['department_name'] ?? ''),
            createdAt: isset($data['created_at']) ? CarbonImmutable::parse((string) $data['created_at']) : null,
        );
    }
}
