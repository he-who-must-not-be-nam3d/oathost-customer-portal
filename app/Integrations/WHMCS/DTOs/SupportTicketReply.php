<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class SupportTicketReply
{
    /**
     * @param  array<int, SupportTicketAttachment>  $attachments
     */
    public function __construct(
        public int $id,
        public string $author,
        public bool $isStaff,
        public ?CarbonImmutable $createdAt,
        public string $message,
        public array $attachments,
    ) {}
}
