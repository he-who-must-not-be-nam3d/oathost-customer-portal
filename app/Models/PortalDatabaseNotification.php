<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

class PortalDatabaseNotification extends DatabaseNotification
{
    protected static function booted(): void
    {
        static::creating(function (self $notification): void {
            if (filled($notification->category)) {
                return;
            }

            $data = is_array($notification->data) ? $notification->data : [];
            $event = is_string($data['event'] ?? null) ? explode(':', $data['event'], 2)[0] : '';
            $category = is_string($data['category'] ?? null) ? $data['category'] : explode('.', $event, 2)[0];

            $notification->category = in_array($category, [
                'account', 'hosting', 'domains', 'billing', 'payments', 'support', 'announcements', 'security',
            ], true) ? $category : 'account';
        });
    }
}
