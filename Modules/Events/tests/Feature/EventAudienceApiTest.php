<?php

namespace Modules\Events\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Core\Services\RoleAssignmentService;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventPass;
use Modules\Member\Models\Member;
use Modules\Member\Models\Membership;
use Modules\Member\Models\MembershipType;
use Tests\TestCase;

class EventAudienceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.deployment_mode' => 'multi',
            'app.organization_base_domain' => 'example.test',
        ]);

        Notification::fake();
        Queue::fake();
        Storage::fake('local');
    }

    public function test_system_and_organization_invitee_types_are_available_without_cross_tenant_leakage(): void
    {
        [$organization, $user] = $this->authorizedUser('events.view');

        $other = Organization::factory()->create([
            'slug' => 'other-org',
        ]);

        $this->actingAs($user)
            ->getJson($this->url($organization, '/api/v1/events/invitee-types'))
            ->assertOk()
            ->assertJsonFragment(['slug' => 'guest'])
            ->assertJsonMissing(['name' => 'Other only']);

        \Modules\Events\Models\EventInviteeType::query()->create([
            'organization_id' => $other->id,
            'name' => 'Other only',
            'slug' => 'other-only',
            'is_system' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->getJson($this->url($organization, '/api/v1/events/invitee-types'))
            ->assertOk()
            ->assertJsonMissing(['name' => 'Other only']);
    }

    public function test_member_search_returns_partial_matches_and_never_leaks_other_organizations(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');

        $member = Member::factory()
            ->forOrganization($organization)
            ->create([
                'membership_number' => 'SAA-0789',
            ]);

        $member->user->update([
            'name' => 'Jonathan Searchable',
            'email' => 'jonathan.searchable@example.test',
        ]);

        // The matching member must have an active Member-module membership.
        $this->createActiveMembership($member);

        $otherOrganization = Organization::factory()->create();

        Member::factory()
            ->forOrganization($otherOrganization)
            ->create([
                'membership_number' => 'SAA-0790',
            ])
            ->user
            ->update([
                'name' => 'Jonathan Other',
            ]);

        $this->actingAs($user)
            ->getJson(
                $this->url(
                    $organization,
                    '/api/v1/events/members/search?search=than%20search'
                )
            )
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $member->id)
            ->assertJsonPath('data.0.name', 'Jonathan Searchable')
            ->assertJsonPath('data.0.membership_number', 'SAA-0789');
    }

    public function test_audience_groups_and_individual_exclusions_are_saved_and_counted(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');

        $event = Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Audience Event',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(5)->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => 'restricted',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $included = Member::factory()
            ->forOrganization($organization)
            ->create();

        $excluded = Member::factory()
            ->forOrganization($organization)
            ->create();

        $this->actingAs($user)
            ->putJson(
                $this->url($organization, "/api/v1/events/{$event->id}/audience"),
                [
                    'selections' => [
                        ['audience_type' => 'all_members'],
                    ],
                    'include_member_ids' => [$included->id],
                    'exclude_member_ids' => [$excluded->id],
                ],
            )
            ->assertOk()
            ->assertJsonPath('data.eligible_count', 1);

        $this->assertDatabaseHas('event_audience_selections', [
            'event_id' => $event->id,
            'audience_type' => 'all_members',
        ]);

        $this->assertDatabaseHas('event_audience_member_overrides', [
            'event_id' => $event->id,
            'member_id' => $excluded->id,
            'action' => 'exclude',
        ]);
    }

    public function test_inviting_an_audience_group_automatically_issues_one_pass_per_member(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');

        $event = Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Group Pass Event',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(5)->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => 'restricted',
            'status' => 'published',
            'published_at' => now(),
        ]);

        Member::factory()
            ->forOrganization($organization)
            ->count(3)
            ->create();

        $this->actingAs($user)
            ->putJson(
                $this->url($organization, "/api/v1/events/{$event->id}/audience"),
                [
                    'selections' => [
                        ['audience_type' => 'all_members'],
                    ],
                    'include_member_ids' => [],
                    'exclude_member_ids' => [],
                ],
            )
            ->assertOk()
            ->assertJsonPath('data.eligible_count', 3);

        $this->actingAs($user)
            ->postJson(
                $this->url($organization, "/api/v1/events/{$event->id}/audience/invite")
            )
            ->assertOk()
            ->assertJsonPath('data.invited', 3)
            ->assertJsonPath('data.skipped', []);

        $this->assertSame(
            3,
            EventPass::query()->where('event_id', $event->id)->count(),
        );

        $this->assertSame(
            3,
            EventPass::query()
                ->where('event_id', $event->id)
                ->where('status', 'active')
                ->count(),
        );

        $this->assertSame(
            3,
            EventPass::query()
                ->where('event_id', $event->id)
                ->whereNotNull('qr_artifact_path')
                ->count(),
        );
    }

    private function createActiveMembership(Member $member): void
    {
        $membershipType = MembershipType::query()->create([
            'organization_id' => $member->organization_id,
            'name' => 'Regular',
            'code' => 'REG',
            'is_active' => true,
        ]);

        Membership::query()->create([
            'member_id' => $member->id,
            'membership_type_id' => $membershipType->id,
            'starts_at' => now()->toDateString(),
            'status' => 'active',
        ]);
    }

    private function authorizedUser(string $permissionCode): array
    {
        $organization = Organization::factory()->create([
            'slug' => 'audience-org',
        ]);

        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Events');

        $user = User::factory()->create();

        $membership = OrganizationMembership::create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $permission = Permission::query()->firstOrCreate(
            ['code' => $permissionCode],
            [
                'module' => 'events',
                'name' => str($permissionCode)->headline(),
            ],
        );

        $role = Role::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Audience Test Role',
            'code' => 'audience_test_'.uniqid(),
        ]);

        $role->permissions()->attach($permission);

        app(RoleAssignmentService::class)->assign(
            $membership,
            $role,
            $organization,
        );

        return [$organization, $user];
    }

    private function url(Organization $organization, string $path): string
    {
        return 'http://'.$organization->slug.'.example.test'.$path;
    }
}
