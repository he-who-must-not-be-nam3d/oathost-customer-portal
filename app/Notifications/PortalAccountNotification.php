<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PortalAccountNotification extends Notification
{
    public function __construct(
        public string $eventKey,
        public string $title,
        public string $message,
    ) {
        $this->id = self::idFor($eventKey);
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (
            config('notifications.email_enabled')
            && $notifiable instanceof User
            && $notifiable->notificationPreference('email', $this->category())
        ) {
            $channels[] = 'mail';
        }

        return $channels;
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => $this->eventKey,
            'category' => $this->category(),
            'title' => $this->title,
            'message' => $this->message,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Hello '.($notifiable->name ?? ''))
            ->line($this->message)
            ->action('View notifications', route('notifications.index'));
    }

    private function category(): string
    {
        $event = explode(':', $this->eventKey, 2)[0];

        return explode('.', $event, 2)[0] ?: 'account';
    }

    public static function idFor(string $eventKey): string
    {
        $hash = hash('sha256', $eventKey);

        return sprintf(
            '%s-%s-5%s-%s-%s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            substr($hash, 13, 3),
            dechex((hexdec($hash[16]) & 0x3) | 0x8).substr($hash, 17, 3),
            substr($hash, 20, 12),
        );
    }
}
