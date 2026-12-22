<?php

namespace App\Integrations\DNS;

final readonly class DnsRecord
{
    public function __construct(
        public string $id,
        public string $type,
        public string $name,
        public string $content,
        public int $ttl,
        public ?int $priority = null,
    ) {}
}
