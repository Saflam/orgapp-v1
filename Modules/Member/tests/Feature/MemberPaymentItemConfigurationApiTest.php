<?php
namespace Modules\Member\Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Member\Models\MembershipType;
use Modules\Member\Tests\Concerns\ActsAsMemberOrganizationUser;
use Tests\TestCase;
class MemberPaymentItemConfigurationApiTest extends TestCase
{
    use RefreshDatabase;
    use ActsAsMemberOrganizationUser;
    public function test_admin_can_create_yearly_specific_date_payment_item_with_central_and_unit_share(): void
    {
        $organization=Organization::factory()->create(['slug' => 'org-' . uniqid()]); $actor=User::factory()->create(); $this->actAsMemberOrganizationAdmin($organization,$actor);
        $type=MembershipType::create(['organization_id'=>$organization->id,'name'=>'Regular','code'=>'REG-'.uniqid(),'is_active'=>true,'metadata'=>[]]);
        $response=$this->postJson($this->organizationUrl($organization, '/api/v1/member-payment-items'),['membership_type_id'=>$type->id,'title'=>'Service Fee','slug'=>'service-fee','is_mandatory'=>true,'is_recurring'=>true,'recurring_period'=>'yearly','recurring_by'=>'specific_date','recurring_date'=>'12-31','rate'=>['amount'=>50,'currency'=>'INR','effective_from'=>'2026-01-01','allocations'=>[['scope_type'=>'organization','percentage'=>20],['scope_type'=>'unit','percentage'=>80]]]]);
        $response->assertCreated()->assertJsonPath('title','Service Fee');
        $this->assertDatabaseHas('member_payment_items',['organization_id'=>$organization->id,'slug'=>'service-fee','is_recurring'=>1,'recurring_date'=>'12-31']);
        $this->assertDatabaseHas('member_payment_item_allocations',['percentage'=>'20.0000']); $this->assertDatabaseHas('member_payment_item_allocations',['percentage'=>'80.0000']);
    }
    public function test_allocation_percentages_must_total_one_hundred(): void
    {
        $organization=Organization::factory()->create(['slug' => 'org-' . uniqid()]); $actor=User::factory()->create(); $this->actAsMemberOrganizationAdmin($organization,$actor); $type=MembershipType::create(['organization_id'=>$organization->id,'name'=>'Regular','code'=>'REG-'.uniqid(),'is_active'=>true,'metadata'=>[]]);
        $this->postJson($this->organizationUrl($organization, '/api/v1/member-payment-items'),['membership_type_id'=>$type->id,'title'=>'Service Fee','slug'=>'service-fee','is_mandatory'=>true,'is_recurring'=>true,'recurring_period'=>'yearly','recurring_by'=>'specific_date','recurring_date'=>'12-31','rate'=>['amount'=>50,'currency'=>'INR','effective_from'=>'2026-01-01','allocations'=>[['scope_type'=>'organization','percentage'=>20],['scope_type'=>'unit','percentage'=>70]]]])->assertStatus(422)->assertJsonValidationErrors(['rate.allocations']);
    }

    public function test_admin_can_configure_a_payment_category_to_affect_membership_status_after_grace_period(): void
    {
        $organization = Organization::factory()->create(['slug' => 'org-' . uniqid()]);
        $actor = User::factory()->create();
        $this->actAsMemberOrganizationAdmin($organization, $actor);

        $response = $this->postJson(
            $this->organizationUrl($organization, '/api/v1/member-payment-items'),
            [
                'title' => 'Annual Subscription',
                'slug' => 'annual-subscription',
                'is_mandatory' => true,
                'is_recurring' => true,
                'recurring_period' => 'yearly',
                'recurring_by' => 'specific_date',
                'recurring_date' => '12-31',
                'affects_membership_status' => true,
                'grace_period_days' => 30,
                'rate' => [
                    'amount' => 100,
                    'currency' => 'KWD',
                    'effective_from' => '2026-01-01',
                    'allocations' => [
                        ['scope_type' => 'organization', 'percentage' => 60],
                        ['scope_type' => 'unit', 'percentage' => 40],
                    ],
                ],
            ],
        );

        $response->assertCreated();
        $this->assertDatabaseHas('member_payment_items', [
            'organization_id' => $organization->id,
            'slug' => 'annual-subscription',
            'affects_membership_status' => 1,
            'grace_period_days' => 30,
        ]);
    }

    public function test_status_affecting_payment_category_requires_explicit_grace_period(): void
    {
        $organization = Organization::factory()->create(['slug' => 'org-' . uniqid()]);
        $actor = User::factory()->create();
        $this->actAsMemberOrganizationAdmin($organization, $actor);

        $this->postJson(
            $this->organizationUrl($organization, '/api/v1/member-payment-items'),
            [
                'title' => 'Annual Subscription',
                'slug' => 'annual-subscription',
                'is_mandatory' => true,
                'is_recurring' => true,
                'recurring_period' => 'yearly',
                'recurring_by' => 'specific_date',
                'recurring_date' => '12-31',
                'affects_membership_status' => true,
                'rate' => [
                    'amount' => 100,
                    'currency' => 'KWD',
                    'effective_from' => '2026-01-01',
                    'allocations' => [
                        ['scope_type' => 'unit', 'percentage' => 100],
                    ],
                ],
            ],
        )->assertStatus(422)->assertJsonValidationErrors(['grace_period_days']);
    }

}
