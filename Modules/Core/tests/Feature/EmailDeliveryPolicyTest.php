<?php

namespace Modules\Core\Tests\Feature;

use App\Listeners\EnforceEmailDeliveryPolicy;
use App\Support\Mail\EmailDeliveryPolicy;
use Illuminate\Notifications\Events\NotificationSending;
use Modules\Core\Notifications\OtpNotification;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailDeliveryPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('email_delivery.test_recipients', [
            'qa@example.com',
            'finance-test@example.com',
        ]);
    }

    public function test_testing_mode_allows_otp_to_the_real_member_address(): void
    {
        config()->set('email_delivery.mode', 'testing');
        $notifiable = Notification::route('mail', 'member@example.com');
        $event = new NotificationSending($notifiable, new OtpNotification('123456'), 'mail');

        $this->assertNull(app(EnforceEmailDeliveryPolicy::class)->handle($event));
    }

    public function test_testing_mode_suppresses_non_otp_email_to_members(): void
    {
        config()->set('email_delivery.mode', 'testing');
        $notifiable = Notification::route('mail', 'member@example.com');
        $event = new NotificationSending($notifiable, new class extends BaseNotification {
            public function via(object $notifiable): array { return ['mail']; }
        }, 'mail');

        $this->assertFalse(app(EnforceEmailDeliveryPolicy::class)->handle($event));
    }

    public function test_testing_mode_allows_non_otp_email_to_allowlisted_recipients(): void
    {
        config()->set('email_delivery.mode', 'testing');
        $notifiable = Notification::route('mail', 'QA@example.com');
        $event = new NotificationSending($notifiable, new class extends BaseNotification {
            public function via(object $notifiable): array { return ['mail']; }
        }, 'mail');

        $this->assertNull(app(EnforceEmailDeliveryPolicy::class)->handle($event));
    }

    public function test_disabled_mode_blocks_even_otp_email(): void
    {
        config()->set('email_delivery.mode', 'disabled');
        $notifiable = Notification::route('mail', 'member@example.com');
        $event = new NotificationSending($notifiable, new OtpNotification('123456'), 'mail');

        $this->assertFalse(app(EnforceEmailDeliveryPolicy::class)->handle($event));
    }

    public function test_normal_mode_allows_all_email_recipients(): void
    {
        config()->set('email_delivery.mode', 'normal');

        $this->assertTrue(app(EmailDeliveryPolicy::class)->allows('member@example.com'));
    }

    public function test_non_mail_notification_channels_are_not_affected(): void
    {
        config()->set('email_delivery.mode', 'disabled');
        $notifiable = Notification::route('mail', 'member@example.com');
        $event = new NotificationSending($notifiable, new OtpNotification('123456'), 'database');

        $this->assertNull(app(EnforceEmailDeliveryPolicy::class)->handle($event));
    }
}
