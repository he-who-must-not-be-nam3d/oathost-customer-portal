<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class TicketAttachmentDownload
{
    public function __construct(
        public string $filename,
        public string $contents,
        public string $contentType,
    ) {}
}
