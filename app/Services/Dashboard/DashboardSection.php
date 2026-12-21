<?php

namespace App\Services\Dashboard;

use App\Enums\SectionStatus;
use Carbon\CarbonImmutable;

final readonly class DashboardSection
{
    public function __construct(
        public SectionStatus $status,
        public mixed $data,
        public ?CarbonImmutable $updatedAt = null,
        public ?string $error = null,
    ) {}

    public static function loading(): self
    {
        return new self(SectionStatus::Loading, null);
    }

    public function hasData(): bool
    {
        return $this->data !== null && $this->data !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'data' => $this->data,
            'updated_at' => $this->updatedAt?->toIso8601String(),
            'error' => $this->error,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            status: SectionStatus::tryFrom((string) ($data['status'] ?? '')) ?? SectionStatus::Error,
            data: $data['data'] ?? null,
            updatedAt: isset($data['updated_at']) ? CarbonImmutable::parse((string) $data['updated_at']) : null,
            error: isset($data['error']) ? (string) $data['error'] : null,
        );
    }
}
