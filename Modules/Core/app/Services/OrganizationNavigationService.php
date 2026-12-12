<?php

namespace Modules\Core\Services;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Permission;
use Modules\Core\Models\Unit;

class OrganizationNavigationService
{
    public function __construct(
        private NavigationRegistry $registry,
        private AuthorizationService $authorization,
        private OrganizationModuleService $modules,
    ) {
    }

    /**
     * Return only navigation entries available to this user in this organization.
     * Permission checks include organization-wide and active unit-scoped assignments.
     *
     * @return array<int, array{
     *     module:string,
     *     label:string,
     *     route:string,
     *     group:?string,
     *     subgroup:?string,
     *     icon:?string,
     *     group_order:int
     * }>
     */
    public function itemsFor(User $user, Organization $organization): array
    {
        if ($user->is_system_admin) {
            return [];
        }

        $items = [];

        foreach ($this->registry->all() as $module => $definitions) {
            if (! $this->modules->isEnabled($organization, $module)) {
                continue;
            }

            foreach ($definitions as $definition) {
                $route = $definition['route'] ?? null;

                if (! is_string($route) || ! Route::has($route)) {
                    continue;
                }

                $permissions = $definition['permissions'] ?? [];

                if (
                    ! is_array($permissions)
                    || $permissions === []
                    || ! $this->hasAnyPermission(
                        $user,
                        $organization,
                        $permissions,
                        (bool) ($definition['unit_scoped'] ?? false),
                    )
                ) {
                    continue;
                }

                $items[] = [
                    'module' => $module,
                    'label' => (string) $definition['label'],
                    'route' => $route,
                    'group' => isset($definition['group'])
                        ? (string) $definition['group']
                        : null,
                    'subgroup' => isset($definition['subgroup'])
                        ? (string) $definition['subgroup']
                        : null,
                    'icon' => isset($definition['icon'])
                        ? (string) $definition['icon']
                        : null,
                    'group_order' => (int) ($definition['group_order'] ?? 1000),
                ];
            }
        }

        usort(
            $items,
            fn (array $left, array $right): int =>
                $left['group_order'] <=> $right['group_order']
        );

        return $items;
    }

    public function canAccessDashboard(User $user, Organization $organization): bool
    {
        if ($user->is_system_admin) {
            return false;
        }

        foreach ($this->registry->all() as $module => $_definitions) {
            if (! $this->modules->isEnabled($organization, $module)) {
                continue;
            }

            $permissionCodes = Permission::query()
                ->whereRaw('LOWER(module) = ?', [mb_strtolower($module)])
                ->pluck('code')
                ->all();

            if (
                $permissionCodes !== []
                && $this->hasAnyPermission(
                    $user,
                    $organization,
                    $permissionCodes
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int, string> $permissions */
    private function hasAnyPermission(
        User $user,
        Organization $organization,
        array $permissions,
        bool $unitScoped = true,
    ): bool {
        $organizationContext = new AuthorizationContext(
            (int) $organization->id
        );

        foreach ($permissions as $permission) {
            if (
                $this->authorization->can(
                    $user,
                    $permission,
                    $organizationContext
                )
            ) {
                return true;
            }
        }

        if (! $unitScoped) {
            return false;
        }

        $unitIds = Unit::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->pluck('id');

        foreach ($unitIds as $unitId) {
            $unitContext = new AuthorizationContext(
                (int) $organization->id,
                (int) $unitId
            );

            foreach ($permissions as $permission) {
                if (
                    $this->authorization->can(
                        $user,
                        $permission,
                        $unitContext
                    )
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
