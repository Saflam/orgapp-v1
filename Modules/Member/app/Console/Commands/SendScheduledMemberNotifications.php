<?php

namespace Modules\Member\Console\Commands;

use Illuminate\Console\Command;
use Modules\Member\Services\MemberScheduledNotificationService;

class SendScheduledMemberNotifications extends Command
{
    protected $signature = 'member:send-scheduled-notifications';

    protected $description = 'Send scheduled membership and identification notifications.';

    public function handle(MemberScheduledNotificationService $service): int
    {
        $subscriptionCount = $service->sendSubscriptionReminders();
        $membershipExpiryCount = $service->sendMembershipExpiryReminders();
        $identificationCount = $service->sendIdentificationExpiryReminders();
        $expiredDormantCount = $service->markExpiredMembershipsDormant();
        $overduePaymentDormantCount = $service->markOverduePaymentMembershipsDormant();

        $this->info("Sent {$subscriptionCount} subscription reminder notification(s).");
        $this->info("Sent {$membershipExpiryCount} membership expiry reminder notification(s).");
        $this->info("Sent {$identificationCount} identification expiry notification(s).");
        $this->info("Moved {$expiredDormantCount} expired membership(s) to dormant.");
        $this->info("Moved {$overduePaymentDormantCount} membership(s) to dormant because of overdue payments.");

        return self::SUCCESS;
    }
}
