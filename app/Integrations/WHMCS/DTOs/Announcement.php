<?php

namespace App\Integrations\WHMCS\DTOs;

use Carbon\CarbonImmutable;

final readonly class Announcement
{
    public function __construct(
        public int $id,
        public string $title,
        public string $body,
        public ?CarbonImmutable $publishedAt,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'published_at' => $this->publishedAt?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (int) $data['id'],
            title: (string) $data['title'],
            body: (string) $data['body'],
            publishedAt: isset($data['published_at']) ? CarbonImmutable::parse((string) $data['published_at']) : null,
        );
    }
}
