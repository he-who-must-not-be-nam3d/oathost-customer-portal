<?php

namespace App\Services\Dashboard;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

class DashboardPresenter
{
    public function __construct(
        private AnnouncementSanitizer $announcements,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(DashboardSnapshot $snapshot, User $user): array
    {
        $customer = $snapshot->section(DashboardSnapshot::CUSTOMER)->data;
        $customer = is_array($customer) ? $customer : null;
        $currency = is_array($customer) ? trim((string) ($customer['currency_code'] ?? '')) : '';
        [$domains, $renewals] = $this->domains($snapshot->section(DashboardSnapshot::DOMAINS)->data, $currency, $user);

        return [
            'customer' => $customer,
            'services' => $this->services($snapshot->section(DashboardSnapshot::HOSTING)->data, $currency, $user),
            'domains' => $domains,
            'upcoming_renewals' => $renewals,
            'invoices' => $this->invoices($snapshot->section(DashboardSnapshot::INVOICES)->data, $currency, $user),
            'payments' => $this->payments($snapshot->section(DashboardSnapshot::PAYMENTS)->data, $currency, $user),
            'tickets' => $this->tickets($snapshot->section(DashboardSnapshot::TICKETS)->data, $user),
            'notifications' => $this->notifications($user),
            'announcements' => $this->announcements($snapshot->section(DashboardSnapshot::ANNOUNCEMENTS)->data, $user),
        ];
    }

    /**
     * @return array{active: array<int, array<string, mixed>>, suspended: array<int, array<string, mixed>>, other: array<int, array<string, mixed>>}
     */
    private function services(mixed $data, string $currency, User $user): array
    {
        $services = ['active' => [], 'suspended' => [], 'other' => []];

        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $status = (string) ($item['status'] ?? 'Unknown');
            $presented = [
                'id' => (int) ($item['id'] ?? 0),
                'product_name' => (string) ($item['product_name'] ?? 'Hosting service'),
                'domain' => trim((string) ($item['domain'] ?? '')),
                'status' => $status,
                'billing_cycle' => (string) ($item['billing_cycle'] ?? ''),
                'next_due_label' => $this->formatDate($this->date($item['next_due_date'] ?? null), $user),
                'recurring_amount' => $this->money((string) ($item['recurring_amount'] ?? '0'), $currency),
            ];

            $group = match (strtolower($status)) {
                'active' => 'active',
                'suspended' => 'suspended',
                default => 'other',
            };

            $services[$group][] = $presented;
        }

        return $services;
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function domains(mixed $data, string $currency, User $user): array
    {
        $domains = [];
        $renewals = [];
        $today = now($user->preferredTimezone())->startOfDay();

        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $name = (string) ($item['domain_name'] ?? '');
            $nextDue = $this->date($item['next_due_date'] ?? null);
            $recurring = $this->money((string) ($item['recurring_amount'] ?? '0'), $currency);

            $domains[] = [
                'id' => (int) ($item['id'] ?? 0),
                'domain_name' => $name,
                'status' => (string) ($item['status'] ?? 'Unknown'),
                'registrar' => (string) ($item['registrar'] ?? ''),
                'expiry_label' => $this->formatDate($this->date($item['expiry_date'] ?? null), $user),
                'next_due_label' => $this->formatDate($nextDue, $user),
                'recurring_amount' => $recurring,
            ];

            if ($nextDue !== null && $nextDue->greaterThanOrEqualTo($today)) {
                $renewals[] = [
                    'domain_name' => $name,
                    'next_due_label' => $this->formatDate($nextDue, $user),
                    'recurring_amount' => $recurring,
                    '_sort' => $nextDue->getTimestamp(),
                ];
            }
        }

        usort($renewals, fn (array $left, array $right): int => $left['_sort'] <=> $right['_sort']);
        $renewals = array_map(function (array $renewal): array {
            unset($renewal['_sort']);

            return $renewal;
        }, array_slice($renewals, 0, 5));

        return [$domains, $renewals];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function invoices(mixed $data, string $currency, User $user): array
    {
        $invoices = [];

        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $id = (int) ($item['id'] ?? 0);
            $number = trim((string) ($item['number'] ?? ''));
            $invoiceCurrency = trim((string) ($item['currency_code'] ?? '')) ?: $currency;

            $invoices[] = [
                'id' => $id,
                'number' => $number !== '' ? $number : '#'.$id,
                'date_label' => $this->formatDate($this->date($item['date'] ?? null), $user),
                'due_date_label' => $this->formatDate($this->date($item['due_date'] ?? null), $user),
                'total_display' => $this->money((string) ($item['total'] ?? '0'), $invoiceCurrency),
                'status' => (string) ($item['status'] ?? 'Unknown'),
                'url' => $id > 0 ? route('billing.invoices.show', $id) : null,
            ];
        }

        return $invoices;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function payments(mixed $data, string $currency, User $user): array
    {
        $payments = [];

        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $invoiceId = isset($item['invoice_id']) ? (int) $item['invoice_id'] : null;

            $payments[] = [
                'id' => (int) ($item['id'] ?? 0),
                'description' => (string) ($item['description'] ?? 'Payment'),
                'gateway' => (string) ($item['gateway'] ?? ''),
                'amount_display' => $this->money((string) ($item['amount'] ?? '0'), $currency),
                'date_label' => $this->formatDate($this->date($item['date'] ?? null), $user, false),
                'url' => $invoiceId !== null && $invoiceId > 0 ? route('billing.invoices.show', $invoiceId) : null,
            ];
        }

        return $payments;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tickets(mixed $data, User $user): array
    {
        $tickets = [];

        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $tickets[] = [
                'id' => (int) ($item['id'] ?? 0),
                'ticket_number' => (string) ($item['ticket_number'] ?? ''),
                'subject' => (string) ($item['subject'] ?? 'Support ticket'),
                'status' => (string) ($item['status'] ?? 'Unknown'),
                'priority' => (string) ($item['priority'] ?? ''),
                'last_reply_label' => $this->formatDate($this->date($item['last_reply_at'] ?? null), $user, false),
            ];
        }

        return $tickets;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function announcements(mixed $data, User $user): array
    {
        $announcements = [];

        foreach (is_array($data) ? $data : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $announcements[] = [
                'id' => (int) ($item['id'] ?? 0),
                'title' => (string) ($item['title'] ?? 'Announcement'),
                'excerpt' => Str::limit($this->announcements->toPlainText((string) ($item['body'] ?? '')), 300),
                'published_label' => $this->formatDate($this->date($item['published_at'] ?? null), $user),
            ];
        }

        return $announcements;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function notifications(User $user): array
    {
        if (! $user->notificationPreference('portal', 'account')) {
            return [];
        }

        return $user->notifications()
            ->where('category', 'account')
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($notification) use ($user): array {
                $data = is_array($notification->data) ? $notification->data : [];

                return [
                    'title' => (string) ($data['title'] ?? 'Account notification'),
                    'message' => (string) ($data['message'] ?? ''),
                    'created_label' => $user->formatDateTime($notification->created_at),
                    'read' => $notification->read_at !== null,
                ];
            })
            ->all();
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function formatDate(?CarbonImmutable $date, User $user, bool $dateOnly = true): string
    {
        return $user->formatDateTime($date, $dateOnly);
    }

    private function money(string $amount, string $currency): string
    {
        $formatted = number_format((float) $amount, 2, '.', ',');

        return $currency !== '' ? $currency.' '.$formatted : $formatted;
    }
}
