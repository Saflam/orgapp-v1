<?php

namespace Modules\Events\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Core\Services\RoleAssignmentService;
use Modules\Events\Models\Event;
use Tests\TestCase;

class EventManagementPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.deployment_mode' => 'multi', 'app.organization_base_domain' => 'example.test']);
    }

    public function test_event_management_page_requires_authentication(): void
    {
        $organization = $this->organization('events-page-guest');

        $this->get('http://'.$organization->slug.'.example.test/organization/events')
            ->assertRedirect();
    }

    public function test_event_management_page_lists_only_events_visible_to_the_user(): void
    {
        [$organization, $user] = $this->authorizedUser();
        Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Visible Event',
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => 'public',
            'status' => 'draft',
        ]);

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events')
            ->assertOk()
            ->assertSee('Events')
            ->assertSee('Visible Event')
            ->assertSee('id="events-csrf-token"', false)
            ->assertSee('const organizationTimezone', false)
            ->assertSee('border: 1px solid #d1d5db', false)
            ->assertSee('min-height: 44px', false);
    }

    public function test_organization_event_manager_can_open_category_management_panel(): void
    {
        [$organization, $user] = $this->authorizedUser(['events.view', 'events.manage']);

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events')
            ->assertOk()
            ->assertSee('Manage categories')
            ->assertSee('Event categories')
            ->assertSee('Add category');
    }

    public function test_attendance_management_controls_follow_the_users_granular_permissions(): void
    {
        [$organization, $user] = $this->authorizedUser([
            'events.view',
            'events.attendance.audit.view',
            'events.attendance.correct',
            'events.participants.no_show',
        ]);
        Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Attendance Admin Event',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->subHour(),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => 'restricted',
            'status' => 'published',
            'published_at' => now()->subDays(2),
        ]);

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events?tab=completed')
            ->assertOk()
            ->assertSee('Attendance management')
            ->assertSee('Scan history')
            ->assertSee('Manual attendance correction')
            ->assertSee('No-show management')
            ->assertSee('data-attendance-audit="1"', false)
            ->assertSee('data-attendance-correct="1"', false)
            ->assertSee('data-no-show="1"', false);
    }

    public function test_attendance_management_sections_are_not_rendered_without_their_permissions(): void
    {
        [$organization, $user] = $this->authorizedUser('events.view');

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events')
            ->assertOk()
            ->assertDontSee('id="attendance-audit-section"', false)
            ->assertDontSee('id="attendance-correction-section"', false)
            ->assertDontSee('id="attendance-no-show-section"', false);
    }

    public function test_user_without_event_view_permission_cannot_open_management_page(): void
    {
        $organization = $this->organization('events-page-denied');
        $user = User::factory()->create();
        OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events')
            ->assertForbidden();
    }



    public function test_event_list_is_split_into_upcoming_completed_and_cancelled_tabs_with_pagination(): void
    {
        [$organization, $user] = $this->authorizedUser();

        foreach (range(1, 17) as $number) {
            Event::query()->create([
                'organization_id' => $organization->id,
                'created_by' => $user->id,
                'title' => 'Upcoming Event '.$number,
                'starts_at' => now()->addDays($number),
                'ends_at' => now()->addDays($number)->addHours(2),
                'timezone' => 'Asia/Kolkata',
                'scope' => 'central',
                'visibility' => 'public',
                'status' => 'draft',
            ]);
        }

        Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Completed Event',
            'starts_at' => now()->subDays(3),
            'ends_at' => now()->subDays(3)->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => 'public',
            'status' => 'published',
            'published_at' => now()->subDays(4),
        ]);

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events')
            ->assertOk()
            ->assertSee('Upcoming')
            ->assertSee('Completed')
            ->assertSee('Showing 1–15 of 17 events')
            ->assertSee('Upcoming Event 1')
            ->assertDontSee('Completed Event');

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events?tab=completed')
            ->assertOk()
            ->assertSee('Completed Event')
            ->assertDontSee('Upcoming Event 1');
    }

    public function test_event_workspace_page_loads_selected_event_and_three_management_tabs_when_authorized(): void
    {
        [$organization, $user] = $this->authorizedUser([
            'events.view',
            'events.invitations.send',
            'events.volunteers.manage',
        ]);

        $event = Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Workspace Event',
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => 'restricted',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('http://'.$organization->slug.'.example.test/organization/events/'.$event->id)
            ->assertOk()
            ->assertSee('Workspace Event')
            ->assertSee('Back to events')
            ->assertSee('data-workspace-tab="details"', false)
            ->assertSee('data-workspace-tab="invitees"', false)
            ->assertSee('data-workspace-tab="volunteers"', false)
            ->assertSee('id="event-list-section"', false);
    }

    private function authorizedUser(string|array $permissions = 'events.view'): array
    {
        $organization = $this->organization('events-page-authorized');
        $user = User::factory()->create();
        $membership = OrganizationMembership::query()->create([
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'status' => 'active',
        ]);
        $permissionCodes = is_array($permissions) ? $permissions : [$permissions];
        $permissionIds = collect($permissionCodes)->map(function (string $code): int {
            $name = str($code)->replace('.', ' ')->title()->toString();

            return (int) Permission::query()->firstOrCreate(
                ['code' => $code],
                ['module' => 'events', 'name' => $name],
            )->id;
        })->all();
        $role = Role::query()->create([
            'organization_id' => $organization->id,
            'name' => 'Events Page Test Role',
            'code' => 'events_page_test_'.uniqid(),
        ]);
        $role->permissions()->attach($permissionIds);
        app(RoleAssignmentService::class)->assign($membership, $role, $organization);

        return [$organization, $user];
    }

    private function organization(string $slug): Organization
    {
        $organization = Organization::factory()->create(['slug' => $slug]);
        $modules = app(OrganizationModuleService::class);
        $modules->enable($organization, 'Core');
        $modules->enable($organization, 'Member');
        $modules->enable($organization, 'Events');

        return $organization;
    }
}
