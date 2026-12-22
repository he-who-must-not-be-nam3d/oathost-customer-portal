<?php

namespace App\Integrations\DNS;

final readonly class DnsRecordInput
{
    public function __construct(
        public string $type,
        public string $name,
        public string $content,
        public int $ttl,
        public ?int $priority = null,
    ) {}
}
