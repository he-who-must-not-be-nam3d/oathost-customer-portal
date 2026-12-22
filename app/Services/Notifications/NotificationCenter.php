<?php

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

class NotificationCenter
{
    /** @var array<string, string> */
    private const CATEGORIES = [
        'account' => 'Account events',
        'hosting' => 'Hosting services',
        'domains' => 'Domains and renewals',
        'billing' => 'Invoices and billing',
        'payments' => 'Payments',
        'support' => 'Support tickets',
        'announcements' => 'Service announcements',
        'security' => 'Security',
    ];

    /**
     * @return array<string, string>
     */
    public function categories(): array
    {
        return self::CATEGORIES;
    }

    /**
     * @return array<string, bool>
     */
    public function preferencesFor(User $user, string $channel): array
    {
        $preferences = [];

        foreach (self::CATEGORIES as $category => $label) {
            $preferences[$category] = $user->notificationPreference($channel, $category);
        }

        return $preferences;
    }

    /**
     * @return array<int, string>
     */
    public function visibleCategories(User $user): array
    {
        return array_keys(array_filter($this->preferencesFor($user, 'portal')));
    }

    public function categoryFor(array $data): string
    {
        $category = $data['category'] ?? null;

        if (is_string($category) && array_key_exists($category, self::CATEGORIES)) {
            return $category;
        }

        $event = $data['event'] ?? null;

        if (is_string($event)) {
            $name = explode(':', $event, 2)[0];
            $category = explode('.', $name, 2)[0];

            if (array_key_exists($category, self::CATEGORIES)) {
                return $category;
            }
        }

        return 'account';
    }

    /**
     * @return Builder<DatabaseNotification>
     */
    public function visibleQuery(User $user): Builder
    {
        $query = $user->notifications()->getQuery();
        $categories = $this->visibleCategories($user);

        return $categories === [] ? $query->whereRaw('1 = 0') : $query->whereIn('category', $categories);
    }

    public function unreadCount(User $user): int
    {
        return $this->visibleQuery($user)->whereNull('read_at')->count();
    }
}
