<?php

namespace App\Integrations\WHMCS\DTOs;

final readonly class SupportTicketDetails
{
    /**
     * @param  array<int, SupportTicketReply>  $replies
     */
    public function __construct(
        public SupportTicket $ticket,
        public int $clientId,
        public array $replies,
    ) {}
}
