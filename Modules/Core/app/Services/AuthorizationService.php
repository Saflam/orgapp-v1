<?php

namespace Modules\Core\Services;

use App\Models\User;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Permission;
use Modules\Core\Models\RoleAssignment;

class AuthorizationService
{
    /** @var array<string, \\App\\Models\\OrganizationMembership|null> */
    private array $membershipCache = [];

    /** @var array<string, bool> */
    private array $superAdminCache = [];

    /** @var array<string, \\Illuminate\\Support\\Collection> */
    private array $assignmentCache = [];

    public function __construct(
        private AuthorizationContributorRegistry $contributorRegistry,
    ) {
    }

    public function can(
        User $user,
        string $permissionCode,
        AuthorizationContext $context,
    ): bool {
        // System administrators manage the platform and initial organization setup;
        // they do not inherit permissions for day-to-day organization operations.
        if ($user->is_system_admin) {
            return false;
        }

        $cacheKey = $user->id . ':' . $context->organizationId;

        if (! array_key_exists($cacheKey, $this->membershipCache)) {
            $this->membershipCache[$cacheKey] = $user->organizationMemberships()
                ->where('organization_id', $context->organizationId)
                ->where('status', 'active')
                ->first();
        }

        $membership = $this->membershipCache[$cacheKey];

        if ($membership === null) {
            return false;
        }

        if (! array_key_exists($cacheKey, $this->superAdminCache)) {
            $this->superAdminCache[$cacheKey] = RoleAssignment::query()
                ->active()
                ->where('organization_membership_id', $membership->id)
                ->where('context_type', 'organization')
                ->where('context_id', $context->organizationId)
                ->whereHas('role', fn ($query) => $query
                    ->whereNull('organization_id')
                    ->where('code', 'super_admin')
                    ->where('is_system', true))
                ->exists();
        }

        if ($this->superAdminCache[$cacheKey]) {
            return Permission::query()
                ->where('code', $permissionCode)
                ->where(function ($query) {
                    $query->whereNull('module')
                        ->orWhereRaw('LOWER(module) <> ?', ['finance']);
                })
                ->exists();
        }

        // Load the user's active, organization-valid role assignments and their
        // permissions once. Navigation checks many permission codes in sequence;
        // querying the same assignments separately for every code caused a
        // substantial N+1 query pattern.
        if (! isset($this->assignmentCache[$cacheKey])) {
            $this->assignmentCache[$cacheKey] = RoleAssignment::query()
                ->active()
                ->where('organization_membership_id', $membership->id)
                ->whereHas('role', function ($query) use ($context) {
                    $query->where(function ($query) use ($context) {
                        $query
                            ->whereNull('organization_id')
                            ->orWhere('organization_id', $context->organizationId);
                    });
                })
                ->with('role.permissions')
                ->get();
        }

        foreach ($this->assignmentCache[$cacheKey] as $assignment) {
            if (
                $this->contextMatches($assignment, $context)
                && $assignment->role?->permissions?->contains('code', $permissionCode)
            ) {
                return true;
            }
        }

        foreach ($this->contributorRegistry->all() as $contributor) {
            if ($contributor->can($user, $permissionCode, $context)) {
                return true;
            }
        }

        return false;
    }

    private function contextMatches(
        RoleAssignment $assignment,
        AuthorizationContext $context,
    ): bool {
        if ($assignment->context_type === 'organization') {
            return (string) $assignment->context_id === (string) $context->organizationId;
        }

        if ($assignment->context_type === 'unit') {
            return $context->unitId !== null
                && (string) $assignment->context_id === (string) $context->unitId;
        }

        return false;
    }
}
