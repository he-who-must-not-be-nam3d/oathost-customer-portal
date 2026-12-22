<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\PortalAccountNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

class PortalNotifier
{
    public function send(User $user, string $event, string $title, string $message): void
    {
        $eventKey = sprintf('%s:user:%d', $event, $user->getKey());
        $notification = new PortalAccountNotification($eventKey, $title, $message);
        $id = PortalAccountNotification::idFor($eventKey);

        if ($user->notifications()->whereKey($id)->exists()) {
            return;
        }

        try {
            $user->notify($notification);
        } catch (QueryException $exception) {
            if (! $user->notifications()->whereKey($id)->exists()) {
                throw $exception;
            }
        } catch (Throwable $exception) {
            if (! $user->notifications()->whereKey($id)->exists()) {
                throw $exception;
            }

            Log::warning('Portal notification email delivery failed after the database notification was stored.', [
                'user_id' => $user->getKey(),
                'category' => explode('.', $event, 2)[0],
                'exception' => $exception::class,
            ]);
        }
    }
}
