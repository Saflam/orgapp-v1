<?php

namespace Modules\Member\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Organization;
use Modules\Member\Enums\MemberPaymentObligationStatus;
use Modules\Member\Enums\MembershipStatus;
use Modules\Member\Models\Member;
use Modules\Member\Models\MemberPaymentItem;
use Modules\Member\Models\MemberPaymentItemRate;
use Modules\Member\Models\MemberPaymentObligation;
use Modules\Member\Models\Membership;
use Modules\Member\Models\MembershipType;
use Modules\Member\Tests\Concerns\ActsAsMemberOrganizationUser;
use Tests\TestCase;

class MemberPaymentManagementPageTest extends TestCase
{
    use RefreshDatabase;
    use ActsAsMemberOrganizationUser;

    public function test_organization_admin_can_open_member_payments_without_generating_all_dues_during_page_load(): void
    {
        $organization = Organization::factory()->create(['slug' => 'payments-' . uniqid()]);
        $this->actAsMemberOrganizationAdmin($organization);

        $member = Member::factory()->create(['organization_id' => $organization->id]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Regular',
            'code' => 'REG-' . uniqid(),
            'is_active' => true,
            'metadata' => [],
        ]);

        $membership = Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'starts_at' => now()->subYear()->toDateString(),
            'status' => MembershipStatus::ACTIVE,
            'metadata' => [],
        ]);

        $recurringItem = MemberPaymentItem::query()->create([
            'organization_id' => $organization->id,
            'membership_type_id' => $membershipType->id,
            'title' => 'Annual Subscription',
            'slug' => 'annual-subscription-' . uniqid(),
            'is_mandatory' => true,
            'is_recurring' => true,
            'recurring_period' => 'yearly',
            'recurring_by' => 'join_date',
            'recurring_date' => null,
            'is_active' => true,
            'metadata' => [],
        ]);
        $rate = MemberPaymentItemRate::query()->create([
            'member_payment_item_id' => $recurringItem->id,
            'amount' => 500,
            'currency' => 'INR',
            'effective_from' => now()->subYears(2)->toDateString(),
            'effective_to' => null,
        ]);
        $rate->allocations()->create([
            'scope_type' => 'organization',
            'percentage' => 100,
        ]);

        // A manually added obligation should appear even though it has no recurring
        // payment-item relationship.
        $manualObligation = MemberPaymentObligation::query()->create([
            'organization_id' => $organization->id,
            'membership_id' => $membership->id,
            'member_id' => $member->id,
            'member_payment_item_id' => null,
            'member_payment_item_rate_id' => null,
            'item_title' => 'Manual Special Contribution',
            'occurrence_key' => null,
            'amount' => 100,
            'discount_amount' => 0,
            'payable_amount' => 100,
            'paid_amount' => 0,
            'currency' => 'INR',
            'status' => MemberPaymentObligationStatus::PENDING,
            'due_at' => now()->toDateString(),
            'metadata' => [],
        ]);

        $this->get($this->organizationUrl($organization, '/organization/member-payments'))
            ->assertOk()
            ->assertSee('Manual Special Contribution')
            ->assertSee('All outstanding payments');

        // The page is read-only. The scheduled command is responsible for creating
        // the annual recurring obligation; a page request must not loop over every
        // active membership and generate obligations synchronously.
        $this->get($this->organizationUrl($organization, '/organization/member-payments/obligations/'.$manualObligation->id.'/modal'))
            ->assertOk()
            ->assertSee('Manual Special Contribution')
            ->assertSee('Net payable')
            ->assertSee('Record payment');

        $this->assertDatabaseCount('member_payment_obligations', 1);
    }

    public function test_page_lists_unpaid_obligations_after_the_due_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 10:00:00'));

        try {
            $organization = Organization::factory()->create(['slug' => 'overdue-payments-' . uniqid()]);
            $this->actAsMemberOrganizationAdmin($organization);

            $member = Member::factory()->create(['organization_id' => $organization->id]);
            $member->user?->update(['name' => 'Overdue Test Member']);

            $membershipType = MembershipType::query()->create([
                'organization_id' => $organization->id,
                'name' => 'Regular',
                'code' => 'REG-' . uniqid(),
                'is_active' => true,
                'metadata' => [],
            ]);

            $membership = Membership::query()->create([
                'member_id' => $member->id,
                'membership_type_id' => $membershipType->id,
                'starts_at' => '2026-01-01',
                'status' => MembershipStatus::ACTIVE,
                'metadata' => [],
            ]);

            // The due date was yesterday (14 December); today is 15 December.
            // The obligation remains unpaid and must appear in the organization list.
            MemberPaymentObligation::query()->create([
                'organization_id' => $organization->id,
                'membership_id' => $membership->id,
                'member_id' => $member->id,
                'member_payment_item_id' => null,
                'member_payment_item_rate_id' => null,
                'item_title' => 'Overdue Annual Contribution',
                'occurrence_key' => null,
                'amount' => 250,
                'discount_amount' => 0,
                'payable_amount' => 250,
                'paid_amount' => 0,
                'currency' => 'INR',
                'status' => MemberPaymentObligationStatus::PENDING,
                'due_at' => '2026-12-14',
                'metadata' => [],
            ]);

            // A paid overdue obligation must not appear in the outstanding list.
            MemberPaymentObligation::query()->create([
                'organization_id' => $organization->id,
                'membership_id' => $membership->id,
                'member_id' => $member->id,
                'member_payment_item_id' => null,
                'member_payment_item_rate_id' => null,
                'item_title' => 'Already Paid Contribution',
                'occurrence_key' => null,
                'amount' => 100,
                'discount_amount' => 0,
                'payable_amount' => 100,
                'paid_amount' => 100,
                'currency' => 'INR',
                'status' => MemberPaymentObligationStatus::PAID,
                'due_at' => '2026-12-14',
                'metadata' => [],
            ]);

            $this->get($this->organizationUrl($organization, '/organization/member-payments'))
                ->assertOk()
                ->assertSee('All outstanding payments')
                ->assertSee('Overdue Test Member')
                ->assertSee('Overdue Annual Contribution')
                ->assertSee('14 Dec 2026')
                ->assertDontSee('Already Paid Contribution');
        } finally {
            Carbon::setTestNow();
        }
    }


    public function test_outstanding_payments_are_paginated_in_database_and_tabs_are_available(): void
    {
        $organization = Organization::factory()->create(['slug' => 'paginated-payments-' . uniqid()]);
        $this->actAsMemberOrganizationAdmin($organization);
        $member = Member::factory()->create(['organization_id' => $organization->id]);
        $membershipType = MembershipType::query()->create([
            'organization_id' => $organization->id, 'name' => 'Regular',
            'code' => 'REG-' . uniqid(), 'is_active' => true, 'metadata' => [],
        ]);
        $membership = Membership::query()->create([
            'member_id' => $member->id, 'membership_type_id' => $membershipType->id,
            'starts_at' => now()->subYear()->toDateString(), 'status' => MembershipStatus::ACTIVE, 'metadata' => [],
        ]);

        for ($i = 1; $i <= 30; $i++) {
            MemberPaymentObligation::query()->create([
                'organization_id' => $organization->id, 'membership_id' => $membership->id,
                'member_id' => $member->id, 'member_payment_item_id' => null,
                'member_payment_item_rate_id' => null, 'item_title' => 'Contribution ' . $i,
                'occurrence_key' => null, 'amount' => 10, 'discount_amount' => 0,
                'payable_amount' => 10, 'paid_amount' => 0, 'currency' => 'KWD',
                'status' => MemberPaymentObligationStatus::PENDING,
                'due_at' => now()->toDateString(), 'metadata' => [],
            ]);
        }

        $this->get($this->organizationUrl($organization, '/organization/member-payments'))
            ->assertOk()->assertSee('Contribution 1')->assertDontSee('Contribution 30')
            ->assertSee('All outstanding payments')->assertSee('All in grace period')->assertSee('Payment History')->assertDontSee('All completed payments')
            ->assertSee('Next');

        $this->get($this->organizationUrl($organization, '/organization/member-payments?page=2'))
            ->assertOk()->assertSee('Contribution 30');

        $this->get($this->organizationUrl($organization, '/organization/member-payments?tab=history'))
            ->assertOk()->assertSee('Payment History')->assertDontSee('Recent payment history')->assertSee('No payment records found.');
    }


}
