<?php

namespace App\Services\Dashboard;

use App\Enums\SectionStatus;
use Carbon\CarbonImmutable;

final readonly class DashboardSnapshot
{
    public const CUSTOMER = 'customer';

    public const HOSTING = 'hosting';

    public const DOMAINS = 'domains';

    public const INVOICES = 'invoices';

    public const PAYMENTS = 'payments';

    public const TICKETS = 'tickets';

    public const ANNOUNCEMENTS = 'announcements';

    public const SECTION_KEYS = [
        self::CUSTOMER,
        self::HOSTING,
        self::DOMAINS,
        self::INVOICES,
        self::PAYMENTS,
        self::TICKETS,
        self::ANNOUNCEMENTS,
    ];

    /**
     * @param  array<string, DashboardSection>  $sections
     */
    public function __construct(
        public array $sections,
        public ?CarbonImmutable $checkedAt = null,
        public ?CarbonImmutable $updatedAt = null,
    ) {}

    public static function loading(): self
    {
        $sections = [];

        foreach (self::SECTION_KEYS as $key) {
            $sections[$key] = DashboardSection::loading();
        }

        return new self($sections);
    }

    public function section(string $key): DashboardSection
    {
        return $this->sections[$key] ?? DashboardSection::loading();
    }

    public function needsRefresh(int $freshSeconds): bool
    {
        return $this->checkedAt === null
            || $this->checkedAt->diffInSeconds(now()) >= max(1, $freshSeconds);
    }

    public function markStale(): self
    {
        $sections = [];

        foreach (self::SECTION_KEYS as $key) {
            $section = $this->section($key);
            $sections[$key] = $section;

            if ($section->status === SectionStatus::Stale) {
                continue;
            }

            if ($section->status === SectionStatus::Error && ! $section->hasData()) {
                continue;
            }

            $sections[$key] = new DashboardSection(
                status: SectionStatus::Stale,
                data: $section->data,
                updatedAt: $section->updatedAt,
                error: $section->error,
            );
        }

        return new self($sections, $this->checkedAt, $this->updatedAt);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $sections = [];

        foreach (self::SECTION_KEYS as $key) {
            $sections[$key] = $this->section($key)->toArray();
        }

        return [
            'sections' => $sections,
            'checked_at' => $this->checkedAt?->toIso8601String(),
            'updated_at' => $this->updatedAt?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $storedSections = is_array($data['sections'] ?? null) ? $data['sections'] : [];
        $sections = [];

        foreach (self::SECTION_KEYS as $key) {
            $section = $storedSections[$key] ?? null;

            $sections[$key] = is_array($section)
                ? DashboardSection::fromArray($section)
                : DashboardSection::loading();
        }

        return new self(
            sections: $sections,
            checkedAt: isset($data['checked_at']) ? CarbonImmutable::parse((string) $data['checked_at']) : null,
            updatedAt: isset($data['updated_at']) ? CarbonImmutable::parse((string) $data['updated_at']) : null,
        );
    }
}
