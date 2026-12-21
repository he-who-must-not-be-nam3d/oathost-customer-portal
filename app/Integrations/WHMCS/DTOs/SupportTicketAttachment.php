<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class SupportTicketAttachment
{
    public function __construct(
        public string $filename,
        public int $relatedId,
        public int $index,
    ) {}
}
