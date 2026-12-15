<?php

namespace Modules\Member\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User;
use Modules\Core\Models\Organization;
use Modules\Member\Models\Member;
use Modules\Member\Services\MemberSearchService;
use Modules\Member\Models\Membership;
use Modules\Member\Models\MembershipType;
use Tests\TestCase;

class MemberSearchServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_searches_partial_names_emails_and_phones_within_the_selected_organization(): void
    {
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();

        $membershipType = MembershipType::create([
            'organization_id' => $organization->id,
            'name' => 'Regular',
            'code' => 'REG',
            'is_active' => true,
        ]);

        $matching = Member::factory()->forOrganization($organization)->forUser(
            User::factory()->create([
                'name' => 'Jonathan Safeer',
                'email' => 'jonathan.safeer@example.test',
                'phone' => '+96555123456',
            ])
        )->create(['membership_number' => 'SAA-0123']);

        $matching->memberships()->create([
            'membership_type_id' => $membershipType->id,
            'starts_at' => now()->toDateString(),
            'status' => 'active',
        ]);

        Member::factory()->forOrganization($otherOrganization)->forUser(
            User::factory()->create([
                'name' => 'Jonathan Other',
                'email' => 'other@example.test',
            ])
        )->create(['membership_number' => 'SAA-0124']);

        $inactiveMember = Member::factory()->forOrganization($organization)->forUser(
            User::factory()->create(['name' => 'Jonathan Inactive'])
        )->create(['membership_number' => 'SAA-0125']);
        \App\Models\OrganizationMembership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $inactiveMember->user_id)
            ->update(['status' => 'inactive']);

        $service = app(MemberSearchService::class);

        $this->assertSame(
            [$matching->id],
            $service->search($organization->id, 'than saf', 10)->modelKeys(),
        );
        $this->assertSame(
            [$matching->id],
            $service->search($organization->id, 'jonathan', 10)->modelKeys(),
        );
        $this->assertSame(
            [$matching->id],
            $service->search($organization->id, 'safeer', 10)->modelKeys(),
        );
        $this->assertSame(
            [$matching->id],
            $service->search($organization->id, 'JONATHAN SAFEER', 10)->modelKeys(),
        );
        $this->assertSame(
            [$matching->id],
            $service->search($organization->id, 'safeer@example', 10)->modelKeys(),
        );
        $this->assertSame(
            [$matching->id],
            $service->search($organization->id, '551234', 10)->modelKeys(),
        );
    }

    public function test_hidden_prefix_members_can_be_found_using_only_the_numeric_sequence(): void
    {
        $organization = Organization::factory()->create();
        app(\Modules\Core\Services\MembershipNumberDisplayService::class)->configure($organization, false);

        $membershipType = MembershipType::create([
            'organization_id' => $organization->id,
            'name' => 'Regular',
            'code' => 'NUM-ONLY',
            'is_active' => true,
        ]);

        $member = Member::factory()->forOrganization($organization)->create([
            'membership_number' => 'SAA-10000',
        ]);
        $member->memberships()->create([
            'membership_type_id' => $membershipType->id,
            'starts_at' => now()->toDateString(),
            'status' => 'active',
        ]);

        $results = app(MemberSearchService::class)->search($organization->id, '10000');

        $this->assertSame([$member->id], $results->modelKeys());
        $this->assertSame('10000', app(MemberSearchService::class)->toSuggestion($results->first())['membership_number']);
    }

    public function test_it_returns_no_results_for_terms_shorter_than_two_characters(): void
    {
        $organization = Organization::factory()->create();
        Member::factory()->forOrganization($organization)->create();

        $this->assertCount(0, app(MemberSearchService::class)->search($organization->id, 'a'));
    }
}
