<?php

namespace Modules\Member\Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Core\Models\IdentificationType;
use Modules\Core\Models\Organization;
use Modules\Core\Models\OrganizationIdentification;
use Modules\Core\Models\Unit;
use Modules\Core\Models\Notification;
use Modules\Core\Services\NotificationChannelRegistry;
use Modules\Core\Services\OrganizationSettingsService;
use Modules\Member\Enums\MembershipStatus;
use Modules\Member\Models\Member;
use Modules\Member\Models\Membership;
use Modules\Member\Models\MembershipType;
use Modules\Member\Models\MemberPaymentItem;
use Modules\Member\Models\MemberPaymentItemRate;
use Modules\Member\Models\UserIdentification;
use Modules\Member\Services\MemberScheduledNotificationService;
use Tests\TestCase;

class MemberScheduledNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscription_due_reminder_is_generated_from_charge_configuration(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $unit = Unit::factory()->create(['organization_id' => $organization->id]);
        $member->update(['unit_id' => $unit->id]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary Member',
            'code' => 'PRIMARY',
            'description' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => Carbon::parse('2026-01-15'),
            'ends_at' => null,
            'metadata' => [],
        ]);
        $definition = MemberPaymentItem::query()->create([
            'organization_id' => $organization->id,
            'membership_type_id' => $membership->membership_type_id,
            'title' => 'Monthly Subscription',
            'slug' => 'subscription-' . uniqid(),
            'is_recurring' => true,
            'recurring_period' => 'monthly',
            'recurring_by' => 'join_date',
            'is_mandatory' => true,
            'is_active' => true,
            'reminder_days_before_due' => 7,
            'reminder_days_after_due' => null,
            'metadata' => [],
        ]);
        $rate = MemberPaymentItemRate::query()->create([
            'member_payment_item_id' => $definition->id,
            'amount' => 50,
            'currency' => 'INR',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);
        $rate->allocations()->create(['scope_type' => 'unit', 'percentage' => 100]);

        $service = app(MemberScheduledNotificationService::class);
        $service->sendSubscriptionReminders(Carbon::parse('2026-10-08'));

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'event' => 'member.payment.due',
        ]);
    }

    public function test_subscription_overdue_reminder_is_generated_after_configured_days(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $unit = Unit::factory()->create(['organization_id' => $organization->id]);
        $member->update(['unit_id' => $unit->id]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary Member',
            'code' => 'PRIMARY',
            'description' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => Carbon::parse('2026-01-15'),
            'ends_at' => null,
            'metadata' => [],
        ]);
        $definition = MemberPaymentItem::query()->create([
            'organization_id' => $organization->id,
            'membership_type_id' => $membership->membership_type_id,
            'title' => 'Monthly Subscription',
            'slug' => 'subscription-' . uniqid(),
            'is_recurring' => true,
            'recurring_period' => 'monthly',
            'recurring_by' => 'join_date',
            'is_mandatory' => true,
            'is_active' => true,
            'reminder_days_before_due' => null,
            'reminder_days_after_due' => 3,
            'metadata' => [],
        ]);
        $rate = MemberPaymentItemRate::query()->create([
            'member_payment_item_id' => $definition->id,
            'amount' => 50,
            'currency' => 'INR',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);
        $rate->allocations()->create(['scope_type' => 'unit', 'percentage' => 100]);

        $service = app(MemberScheduledNotificationService::class);
        $service->sendSubscriptionReminders(Carbon::parse('2026-01-18'));

        $this->assertDatabaseHas('notifications', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'event' => 'member.payment.overdue',
        ]);
    }

    public function test_subscription_overdue_reminder_is_not_duplicated_on_repeated_runs(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $unit = Unit::factory()->create(['organization_id' => $organization->id]);
        $member->update(['unit_id' => $unit->id]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary Member',
            'code' => 'PRIMARY',
            'description' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => Carbon::parse('2026-01-15'),
            'ends_at' => null,
            'metadata' => [],
        ]);
        $definition = MemberPaymentItem::query()->create([
            'organization_id' => $organization->id,
            'membership_type_id' => $membership->membership_type_id,
            'title' => 'Monthly Subscription',
            'slug' => 'subscription-' . uniqid(),
            'is_recurring' => true,
            'recurring_period' => 'monthly',
            'recurring_by' => 'join_date',
            'is_mandatory' => true,
            'is_active' => true,
            'reminder_days_before_due' => null,
            'reminder_days_after_due' => 3,
            'metadata' => [],
        ]);
        $rate = MemberPaymentItemRate::query()->create([
            'member_payment_item_id' => $definition->id,
            'amount' => 50,
            'currency' => 'INR',
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);
        $rate->allocations()->create(['scope_type' => 'unit', 'percentage' => 100]);

        $service = app(MemberScheduledNotificationService::class);
        $today = Carbon::parse('2026-01-18');
        $service->sendSubscriptionReminders($today);
        $service->sendSubscriptionReminders($today);

        $this->assertSame(1, Notification::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->where('event', 'member.payment.overdue')
            ->count());
    }

    public function test_identification_expiry_uses_organization_specific_configuration(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $unit = Unit::factory()->create(['organization_id' => $organization->id]);
        $member->update(['unit_id' => $unit->id]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary Member',
            'code' => 'PRIMARY',
            'description' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => Carbon::parse('2026-01-01'),
            'ends_at' => null,
            'metadata' => [],
        ]);
        $identificationType = IdentificationType::query()->create([
            'code' => 'passport',
            'name' => 'Passport',
        ]);
        OrganizationIdentification::query()->create([
            'organization_id' => $organization->id,
            'identification_type_id' => $identificationType->id,
            'is_enabled' => true,
            'is_required' => false,
            'requires_document' => false,
            'has_expiry' => true,
            'expiry_reminder_days' => [30],
        ]);
        UserIdentification::query()->create([
            'user_id' => $user->id,
            'identification_type_id' => $identificationType->id,
            'identification_number' => 'P123456',
            'expires_at' => '2026-11-07',
        ]);

        $service = app(MemberScheduledNotificationService::class);
        $service->sendIdentificationExpiryReminders(Carbon::parse('2026-10-08'));

        $notification = Notification::query()->where('event', 'member.identification.expiry')->first();
        $this->assertNotNull($notification);
        $this->assertSame('passport', $notification->data['identification_type_code']);
    }

    public function test_membership_expiry_reminder_uses_organization_config_and_is_not_duplicated(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'membership_number' => 'M-EXP-001',
        ]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary Member',
            'code' => 'PRIMARY',
            'description' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => '2025-10-01',
            'ends_at' => '2026-10-31',
            'metadata' => [],
        ]);
        app(OrganizationSettingsService::class)->set($organization, 'membership.expiry_reminder_days', '30,7');

        $service = app(MemberScheduledNotificationService::class);
        $today = Carbon::parse('2026-10-01');
        $this->assertSame(1, $service->sendMembershipExpiryReminders($today));
        $this->assertSame(0, $service->sendMembershipExpiryReminders($today));

        $this->assertSame(1, Notification::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->where('event', 'member.membership.expiry')
            ->count());
    }

    public function test_membership_on_or_past_expiry_date_is_moved_to_dormant_idempotently(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary Member',
            'code' => 'PRIMARY',
            'description' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => '2025-10-01',
            'ends_at' => '2026-09-30',
            'metadata' => [],
        ]);

        $service = app(MemberScheduledNotificationService::class);
        $today = Carbon::parse('2026-10-01');
        $this->assertSame(1, $service->markExpiredMembershipsDormant($today));
        $this->assertSame(MembershipStatus::DORMANT, $membership->fresh()->status);
        $this->assertSame(0, $service->markExpiredMembershipsDormant($today));
    }


    public function test_overdue_payment_category_moves_membership_to_dormant_only_after_its_grace_period(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $unit = Unit::factory()->create(['organization_id' => $organization->id]);
        $member->update(['unit_id' => $unit->id]);
        $type = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary',
            'code' => 'PRIMARY',
            'is_active' => true,
            'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => '2026-01-01',
            'ends_at' => null,
            'metadata' => [],
        ]);
        $item = MemberPaymentItem::query()->create([
            'organization_id' => $organization->id,
            'membership_type_id' => $type->id,
            'title' => 'Annual Subscription',
            'slug' => 'annual-subscription',
            'is_mandatory' => true,
            'is_recurring' => false,
            'is_active' => true,
            'affects_membership_status' => true,
            'grace_period_days' => 30,
            'metadata' => [],
        ]);
        $rate = MemberPaymentItemRate::query()->create([
            'member_payment_item_id' => $item->id,
            'amount' => 100,
            'currency' => 'KWD',
            'effective_from' => '2025-01-01',
        ]);
        $rate->allocations()->create(['scope_type' => 'unit', 'percentage' => 100]);

        app(\Modules\Member\Services\MemberPaymentService::class)
            ->syncOutstandingObligations($membership, '2026-01-01');

        $service = app(MemberScheduledNotificationService::class);
        $this->assertSame(0, $service->markOverduePaymentMembershipsDormant(Carbon::parse('2026-01-30')));
        $this->assertSame(MembershipStatus::ACTIVE, $membership->fresh()->status);

        $this->assertSame(1, $service->markOverduePaymentMembershipsDormant(Carbon::parse('2026-01-31')));
        $this->assertSame(MembershipStatus::DORMANT, $membership->fresh()->status);
        $this->assertSame('payment_overdue', $membership->fresh()->status_reason_code);
        $this->assertSame(0, $service->markOverduePaymentMembershipsDormant(Carbon::parse('2026-02-01')));
    }

    public function test_overdue_category_without_status_impact_does_not_make_membership_dormant(): void
    {
        Queue::fake();
        $organization = Organization::factory()->create();
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
        ]);
        $unit = Unit::factory()->create(['organization_id' => $organization->id]);
        $member->update(['unit_id' => $unit->id]);
        $type = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Primary',
            'code' => 'PRIMARY',
            'is_active' => true,
            'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => MembershipStatus::ACTIVE,
            'starts_at' => '2026-01-01',
            'ends_at' => null,
            'metadata' => [],
        ]);
        $item = MemberPaymentItem::query()->create([
            'organization_id' => $organization->id,
            'membership_type_id' => $type->id,
            'title' => 'Welfare Fund',
            'slug' => 'welfare-fund',
            'is_mandatory' => true,
            'is_recurring' => false,
            'is_active' => true,
            'affects_membership_status' => false,
            'grace_period_days' => 0,
            'metadata' => [],
        ]);
        $rate = MemberPaymentItemRate::query()->create([
            'member_payment_item_id' => $item->id,
            'amount' => 25,
            'currency' => 'KWD',
            'effective_from' => '2025-01-01',
        ]);
        $rate->allocations()->create(['scope_type' => 'unit', 'percentage' => 100]);

        app(\Modules\Member\Services\MemberPaymentService::class)
            ->syncOutstandingObligations($membership, '2026-01-01');

        $this->assertSame(
            0,
            app(MemberScheduledNotificationService::class)
                ->markOverduePaymentMembershipsDormant(Carbon::parse('2026-12-15')),
        );
        $this->assertSame(MembershipStatus::ACTIVE, $membership->fresh()->status);
    }

}
