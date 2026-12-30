<?php

namespace Modules\Core\Tests\Feature\Organization\Ui;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Core\Models\Organization;
use Tests\TestCase;

class OrganizationIdentificationSettingsContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_open_identification_settings_for_an_explicit_organization(): void
    {
        $admin = User::factory()->create(['is_system_admin' => true]);
        $organization = Organization::factory()->create();

        $this->actingAs($admin)
            ->get(route('core.organizations.identifications', $organization))
            ->assertOk()
            ->assertSee('Identification requirements');
    }

    public function test_non_system_admin_cannot_open_system_identification_settings(): void
    {
        $user = User::factory()->create(['is_system_admin' => false]);
        $organization = Organization::factory()->create();

        $this->actingAs($user)
            ->get(route('core.organizations.identifications', $organization))
            ->assertForbidden();
    }
}
