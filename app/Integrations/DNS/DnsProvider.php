<?php

namespace App\Integrations\DNS;

interface DnsProvider
{
    /**
     * @return array<int, DnsRecord>
     */
    public function records(string $zone): array;

    public function createRecord(string $zone, DnsRecordInput $record): void;

    public function updateRecord(string $zone, string $recordId, DnsRecordInput $record): void;

    public function deleteRecord(string $zone, string $recordId): void;
}
