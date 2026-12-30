<?php

namespace Modules\Events\Tests\Feature;

use App\Models\OrganizationMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Notification;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Role;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Core\Services\RoleAssignmentService;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventParticipant;
use Modules\Events\Models\EventPass;
use Modules\Events\Models\EventPassAttendee;
use Modules\Events\Notifications\EventLifecycleNotification;
use Modules\Member\Models\Member;
use Tests\TestCase;

class EventParticipantApiTest extends TestCase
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

    public function test_authorized_user_can_invite_an_organization_member(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $member = Member::factory()->forOrganization($organization)->create();

        $this->actingAs($user)
            ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants"), [
                'participant_type' => 'member',
                'member_id' => $member->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.participant_type', 'member')
            ->assertJsonPath('data.member_id', $member->id)
            ->assertJsonPath('data.status', 'invited')
            ->assertJsonPath('data.pass', null);

        $this->assertDatabaseHas('event_participants', [
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'member_id' => $member->id,
            'participant_type' => 'member',
            'status' => 'invited',
        ]);
        $this->assertDatabaseMissing('event_passes', ['event_id' => $event->id]);
        Queue::assertNothingPushed();
    }

    public function test_authorized_user_can_invite_a_guest(): void
    {
        Notification::fake();
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $event = $this->publishedRestrictedEvent($organization, $user);

        $this->actingAs($user)
            ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants"), [
                'participant_type' => 'guest',
                'name' => 'Guest Person',
                'email' => 'guest@example.test',
                'phone' => '+919876543210',
            ])
            ->assertCreated()
            ->assertJsonPath('data.participant_type', 'guest')
            ->assertJsonPath('data.name', 'Guest Person')
            ->assertJsonPath('data.email', 'guest@example.test')
            ->assertJsonPath('data.status', 'invited');

        Notification::assertNothingSent();
    }

    public function test_invitation_email_is_sent_only_after_explicit_admin_action(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $participant = EventParticipant::query()->create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'participant_type' => 'guest',
            'name' => 'Email Guest',
            'email' => 'email-guest@example.test',
            'status' => 'invited',
            'invited_by' => $user->id,
            'invited_at' => now(),
        ]);

        $this->actingAs($user)
            ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants/{$participant->id}/send-invitation"))
            ->assertAccepted()
            ->assertJsonPath('data.participant_id', $participant->id)
            ->assertJsonPath('data.notification_status', 'queued');

        $this->assertDatabaseHas('event_passes', [
            'event_id' => $event->id,
            'event_participant_id' => $participant->id,
            'notification_delivery_status' => 'queued',
        ]);
        Queue::assertPushed(\Modules\Events\Jobs\DeliverEventPassEmail::class, 1);
    }

    public function test_bulk_invitation_email_creates_a_separate_pass_and_delivery_for_each_invitee(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $participants = collect(['first@example.test', 'second@example.test'])->map(fn ($email) => EventParticipant::query()->create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'participant_type' => 'guest',
            'name' => 'Guest '.str($email)->before('@'),
            'email' => $email,
            'status' => 'invited',
            'invited_by' => $user->id,
            'invited_at' => now(),
        ]));

        $this->actingAs($user)
            ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants/send-invitations"), [
                'participant_ids' => $participants->pluck('id')->all(),
            ])
            ->assertAccepted()
            ->assertJsonPath('data.queued', 2)
            ->assertJsonPath('data.failed', 0);

        $this->assertSame(2, EventPass::query()->where('event_id', $event->id)->count());
        Queue::assertPushed(\Modules\Events\Jobs\DeliverEventPassEmail::class, 2);
    }

    public function test_member_from_another_organization_cannot_be_invited(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $otherOrganization = Organization::factory()->create(['slug' => 'org-two']);
        $member = Member::factory()->forOrganization($otherOrganization)->create();

        $this->actingAs($user)
            ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants"), [
                'participant_type' => 'member',
                'member_id' => $member->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_id']);

        $this->assertDatabaseMissing('event_participants', [
            'event_id' => $event->id,
            'member_id' => $member->id,
        ]);
    }

    public function test_duplicate_member_invitation_is_rejected(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $member = Member::factory()->forOrganization($organization)->create();
        $endpoint = $this->url($organization, "/api/v1/events/{$event->id}/participants");
        $payload = ['participant_type' => 'member', 'member_id' => $member->id];

        $this->actingAs($user)->postJson($endpoint, $payload)->assertCreated();
        $this->actingAs($user)->postJson($endpoint, $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['member_id']);
    }

    public function test_user_without_invitation_permission_cannot_invite_participants(): void
    {
        [$organization, $user] = $this->authorizedUser('events.view');
        $event = $this->publishedRestrictedEvent($organization, $user);

        $this->actingAs($user)
            ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants"), [
                'participant_type' => 'guest',
                'name' => 'Guest Person',
                'email' => 'guest@example.test',
            ])
            ->assertForbidden();
    }

    public function test_participants_cannot_be_invited_to_draft_or_public_events(): void
    {
        [$organization, $user] = $this->authorizedUser('events.invitations.send');
        $draft = $this->event($organization, $user, 'draft', 'restricted');
        $public = $this->event($organization, $user, 'published', 'public');

        foreach ([$draft, $public] as $event) {
            $this->actingAs($user)
                ->postJson($this->url($organization, "/api/v1/events/{$event->id}/participants"), [
                    'participant_type' => 'guest',
                    'name' => 'Guest Person',
                    'email' => 'guest-'. $event->id .'@example.test',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['event']);
        }
    }

    public function test_participant_listing_includes_limited_group_roster_fields_for_attendance_management(): void
    {
        [$organization, $user] = $this->authorizedUser('events.view');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $participant = EventParticipant::query()->create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'participant_type' => 'guest',
            'name' => 'Group Organizer',
            'email' => 'organizer@example.test',
            'status' => 'invited',
            'invited_at' => now(),
        ]);
        $pass = EventPass::query()->create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'event_participant_id' => $participant->id,
            'token_hash' => hash('sha256', bin2hex(random_bytes(32))),
            'status' => 'active',
            'capacity' => 2,
            'current_inside' => 0,
            'issued_at' => now(),
            'issued_by' => $user->id,
        ]);
        $attendee = EventPassAttendee::query()->create([
            'organization_id' => $organization->id,
            'event_id' => $event->id,
            'event_pass_id' => $pass->id,
            'name' => 'Roster Guest',
            'email' => 'private-attendee@example.test',
            'category' => 'guest',
            'status' => 'outside',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->getJson($this->url($organization, "/api/v1/events/{$event->id}/participants?per_page=100"))
            ->assertOk()
            ->assertJsonPath('data.0.pass.id', $pass->id)
            ->assertJsonPath('data.0.pass.attendees.0.id', $attendee->id)
            ->assertJsonPath('data.0.pass.attendees.0.name', 'Roster Guest')
            ->assertJsonPath('data.0.pass.attendees.0.status', 'outside')
            ->assertJsonMissingPath('data.0.pass.attendees.0.email');
    }

    public function test_participant_listing_is_scoped_to_the_current_organization(): void
    {
        [$organization, $user] = $this->authorizedUser('events.view');
        $event = $this->publishedRestrictedEvent($organization, $user);
        $otherOrganization = Organization::factory()->create(['slug' => 'org-two']);
        $otherUser = User::factory()->create();
        $otherEvent = $this->publishedRestrictedEvent($otherOrganization, $otherUser);

        $this->actingAs($user)
            ->getJson($this->url($organization, "/api/v1/events/{$otherEvent->id}/participants"))
            ->assertNotFound();

        $this->actingAs($user)
            ->getJson($this->url($organization, "/api/v1/events/{$event->id}/participants"))
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    private function authorizedUser(string $permissionCode): array
    {
        $organization = Organization::factory()->create(['slug' => 'org-one']);

        $moduleService = app(OrganizationModuleService::class);
        $moduleService->enable($organization, 'Core');
        $moduleService->enable($organization, 'Member');
        $moduleService->enable($organization, 'Events');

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
            'name' => 'Events Participant Test Role',
            'code' => 'events_participant_test_'.uniqid(),
        ]);
        $role->permissions()->attach($permission);
        app(RoleAssignmentService::class)->assign($membership, $role, $organization);

        return [$organization, $user];
    }

    private function publishedRestrictedEvent(Organization $organization, User $user): Event
    {
        return $this->event($organization, $user, 'published', 'restricted');
    }

    private function event(Organization $organization, User $user, string $status, string $visibility): Event
    {
        return Event::query()->create([
            'organization_id' => $organization->id,
            'created_by' => $user->id,
            'title' => 'Participant Test Event',
            'starts_at' => now()->addDays(10),
            'ends_at' => now()->addDays(10)->addHours(2),
            'timezone' => 'Asia/Kolkata',
            'scope' => 'central',
            'visibility' => $visibility,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);
    }

    private function url(Organization $organization, string $path): string
    {
        return 'http://'.$organization->slug.'.example.test'.$path;
    }
}
