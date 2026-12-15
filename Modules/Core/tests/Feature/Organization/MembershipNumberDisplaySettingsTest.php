<?php

namespace Modules\Core\Tests\Feature\Organization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Modules\Core\Services\AuthenticationService;
use Modules\Core\Services\MembershipNumberDisplayService;
use Modules\Member\Models\Member;
use Tests\TestCase;

class MembershipNumberDisplaySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_prefix_is_shown_by_default_for_existing_organizations(): void
    {
        $organization = Organization::factory()->create();
        $service = app(MembershipNumberDisplayService::class);

        $this->assertTrue($service->showPrefix($organization));
        $this->assertSame('SAA-0001', $service->format($organization, 'SAA-0001'));
    }

    public function test_prefix_can_be_hidden_without_changing_the_stored_membership_number(): void
    {
        $organization = Organization::factory()->create([
            'settings' => [
                'membership_numbering' => [
                    'base_prefix' => 'SA',
                    'series' => 'A',
                    'next_sequence' => 2,
                    'initialized' => true,
                ],
            ],
        ]);

        $service = app(MembershipNumberDisplayService::class);
        $service->updateShowPrefix($organization, false);

        $this->assertSame('0001', $service->format($organization->fresh(), 'SAA-0001'));
        $this->assertSame(
            ['base_prefix' => 'SA', 'series' => 'A', 'next_sequence' => 2, 'initialized' => true],
            $organization->fresh()->settings['membership_numbering'],
        );
    }

    public function test_member_display_accessor_uses_organization_setting_but_keeps_stored_number_unchanged(): void
    {
        $organization = Organization::factory()->create();
        app(MembershipNumberDisplayService::class)->configure($organization, false);

        $member = Member::factory()
            ->forOrganization($organization)
            ->create(['membership_number' => 'SAA-0001']);

        $this->assertSame('0001', $member->fresh()->display_membership_number);
        $this->assertSame('SAA-0001', $member->fresh()->membership_number);
    }

    public function test_system_admin_can_update_membership_number_prefix_visibility(): void
    {
        $organization = Organization::factory()->create();
        $systemAdmin = User::factory()->create(['is_system_admin' => true]);
        $token = app(AuthenticationService::class)->createApiToken($systemAdmin);

        $this->withToken($token)
            ->putJson("/api/v1/system/organizations/{$organization->id}/membership-number-display", [
                'show_prefix' => false,
            ])
            ->assertOk()
            ->assertJsonPath('settings.show_prefix', false)
            ->assertJsonPath('settings.locked', true);

        $this->assertFalse(
            app(MembershipNumberDisplayService::class)->showPrefix($organization->fresh())
        );
    }

    public function test_system_admin_cannot_change_membership_number_mode_with_a_second_api_request(): void
    {
        $organization = Organization::factory()->create();
        $systemAdmin = User::factory()->create(['is_system_admin' => true]);
        $token = app(AuthenticationService::class)->createApiToken($systemAdmin);

        $this->withToken($token)
            ->putJson("/api/v1/system/organizations/{$organization->id}/membership-number-display", [
                'show_prefix' => false,
            ])
            ->assertOk();

        $this->withToken($token)
            ->putJson("/api/v1/system/organizations/{$organization->id}/membership-number-display", [
                'show_prefix' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['show_prefix']);
    }

    public function test_non_system_admin_cannot_update_membership_number_prefix_visibility(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create(['is_system_admin' => false]);
        $token = app(AuthenticationService::class)->createApiToken($user);

        $this->withToken($token)
            ->putJson("/api/v1/system/organizations/{$organization->id}/membership-number-display", [
                'show_prefix' => false,
            ])
            ->assertForbidden();
    }

    public function test_membership_number_mode_cannot_be_changed_after_selection(): void
    {
        $organization = Organization::factory()->create();
        $service = app(MembershipNumberDisplayService::class);
        $service->configure($organization, false);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->configure($organization->fresh(), true);
    }

    public function test_hidden_prefix_mode_must_be_selected_before_a_membership_number_is_issued(): void
    {
        $organization = Organization::factory()->create();
        Member::factory()->forOrganization($organization)->create(['membership_number' => 'SAA-0001']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(MembershipNumberDisplayService::class)->configure($organization, false);
    }

    public function test_invalid_prefix_visibility_value_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $systemAdmin = User::factory()->create(['is_system_admin' => true]);
        $token = app(AuthenticationService::class)->createApiToken($systemAdmin);

        $this->withToken($token)
            ->putJson("/api/v1/system/organizations/{$organization->id}/membership-number-display", [
                'show_prefix' => 'sometimes',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['show_prefix']);
    }
}
