<?php

namespace App\Listeners;

use App\Support\Mail\EmailDeliveryPolicy;
use Illuminate\Notifications\Events\NotificationSending;

class EnforceEmailDeliveryPolicy
{
    public function __construct(private readonly EmailDeliveryPolicy $policy)
    {
    }

    /**
     * Returning false from NotificationSending prevents the mail channel send.
     */
    public function handle(NotificationSending $event): bool|null
    {
        if ($event->channel !== 'mail') {
            return null;
        }

        if ($this->policy->shouldDeliverToNotification(
            $event->notifiable,
            $event->notification,
            $event->channel,
        )) {
            return null;
        }

        $recipient = method_exists($event->notifiable, 'routeNotificationFor')
            ? $event->notifiable->routeNotificationFor('mail', $event->notification)
            : ($event->notifiable->email ?? '');

        $this->policy->logSuppressed(
            is_array($recipient) ? implode(',', $recipient) : (string) $recipient,
            get_class($event->notification),
        );

        return false;
    }
}
