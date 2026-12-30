<?php

namespace App\Support\Mail;

use Illuminate\Support\Facades\Log;

class EmailDeliveryPolicy
{
    public function mode(): string
    {
        $mode = strtolower(trim((string) config('email_delivery.mode', 'normal')));

        return in_array($mode, ['normal', 'testing', 'disabled'], true)
            ? $mode
            : 'disabled';
    }

    /** Determine whether an email may be sent to the supplied recipient. */
    public function allows(string $recipient, bool $isOtp = false): bool
    {
        $mode = $this->mode();

        if ($mode === 'disabled') {
            return false;
        }

        if ($mode === 'normal' || ($mode === 'testing' && $isOtp)) {
            return true;
        }

        $recipient = mb_strtolower(trim($recipient));
        $testRecipients = collect(config('email_delivery.test_recipients', []))
            ->map(fn ($email): string => mb_strtolower(trim((string) $email)))
            ->filter()
            ->all();

        return $recipient !== '' && in_array($recipient, $testRecipients, true);
    }

    public function shouldDeliverToNotification(object $notifiable, object $notification, string $channel): bool
    {
        if ($channel !== 'mail') {
            return true;
        }

        $isOtp = $notification instanceof \Modules\Core\Notifications\OtpNotification;
        $recipient = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('mail', $notification)
            : ($notifiable->email ?? null);

        if (is_array($recipient)) {
            return count($recipient) > 0
                && collect($recipient)->every(fn ($address): bool => $this->allows((string) $address, $isOtp));
        }

        return $this->allows((string) ($recipient ?? ''), $isOtp);
    }

    public function logSuppressed(string $recipient, string $context): void
    {
        Log::info('Application email suppressed by delivery policy.', [
            'context' => $context,
            'recipient' => $this->maskAddress($recipient),
            'mode' => $this->mode(),
        ]);
    }

    private function maskAddress(string $address): string
    {
        if (! str_contains($address, '@')) {
            return '[unavailable]';
        }

        [$name, $domain] = explode('@', $address, 2);

        return mb_substr($name, 0, 1) . '***@' . $domain;
    }
}
