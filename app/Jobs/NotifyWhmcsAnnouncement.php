<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class NotifyWhmcsAnnouncement implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public int $uniqueFor = 3600;

    public function __construct(
        public int $userId,
        public int $customerId,
        public string $eventId,
        public string $title,
        public string $message,
    ) {}

    public function uniqueId(): string
    {
        return 'whmcs-announcement:'.$this->eventId.':user:'.$this->userId;
    }

    public function handle(PortalNotifier $notifier): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null || ! $user->isProvisioned() || $user->whmcs_customer_id !== $this->customerId) {
            return;
        }

        $notifier->send(
            $user,
            'announcements.whmcs_announcement:'.$this->eventId,
            $this->title,
            $this->message,
        );
    }
}
