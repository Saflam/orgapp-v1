<?php

namespace Modules\Committee\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\Committee\Enums\CommitteeMembershipStatus;
use Modules\Committee\Enums\CommitteeStatus;
use Modules\Committee\Enums\CommitteeTermStatus;
use Modules\Committee\Enums\DesignationScope;
use Modules\Committee\Models\CommitteeMembership;
use Modules\Core\Contracts\AuthorizationContributor;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\OrganizationModule;
use Modules\Core\Models\Permission;
use Modules\Member\Models\Member;

class CommitteeAuthorizationContributor implements AuthorizationContributor
{
    /** @var array<string, \\Modules\\Core\\Models\\Permission|null> */
    private array $permissionCache = [];

    /** @var array<string, bool> */
    private array $moduleEnabledCache = [];

    /** @var array<string, Member|null> */
    private array $memberCache = [];

    /** @var array<int, \\Illuminate\\Support\\Collection> */
    private array $membershipCache = [];

    public function can(
        User $user,
        string $permissionCode,
        AuthorizationContext $context,
    ): bool {
        if (! array_key_exists($permissionCode, $this->permissionCache)) {
            $this->permissionCache[$permissionCode] = Permission::query()
                ->where('code', $permissionCode)
                ->first();
        }

        $permission = $this->permissionCache[$permissionCode];

        if (
            ! $permission
            || ! $this->permissionModuleIsEnabled($context->organizationId, $permission->module)
        ) {
            return false;
        }

        $memberKey = $user->id . ':' . $context->organizationId;

        if (! array_key_exists($memberKey, $this->memberCache)) {
            $this->memberCache[$memberKey] = Member::query()
                ->where('organization_id', $context->organizationId)
                ->where('user_id', $user->id)
                ->first();
        }

        $member = $this->memberCache[$memberKey];

        if (! $member) {
            return false;
        }

        // The same effective memberships and designation permissions are used
        // for every permission check during dashboard/navigation rendering.
        // Keep them in memory for this request instead of re-running the
        // membership/term/designation joins for every Finance permission.
        if (! isset($this->membershipCache[$member->id])) {
            $today = Carbon::today();

            $this->membershipCache[$member->id] = CommitteeMembership::query()
                ->where('member_id', $member->id)
                ->where('status', CommitteeMembershipStatus::ACTIVE)
                ->where(function ($query) use ($today): void {
                    $query->whereNull('start_date')->orWhereDate('start_date', '<=', $today);
                })
                ->where(function ($query) use ($today): void {
                    $query->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
                })
                ->whereHas('committeeTerm', function ($query) use ($context, $today): void {
                    $query
                        ->where('status', CommitteeTermStatus::ACTIVE)
                        ->whereDate('start_date', '<=', $today)
                        ->whereDate('end_date', '>=', $today)
                        ->whereHas('committee', function ($query) use ($context): void {
                            $query
                                ->where('organization_id', $context->organizationId)
                                ->where('status', CommitteeStatus::ACTIVE)
                                ->whereHas('organization.modules', function ($query): void {
                                    $query
                                        ->where('module', 'Committee')
                                        ->where('is_enabled', true);
                                });
                        });
                })
                ->whereHas('designation', function ($query) use ($context): void {
                    $query->where('organization_id', $context->organizationId);
                })
                ->with([
                    'designation.permissions',
                    'committeeTerm.committee',
                ])
                ->get();
        }

        $memberships = $this->membershipCache[$member->id];

        foreach ($memberships as $membership) {
            $committee = $membership->committeeTerm?->committee;
            $designation = $membership->designation;

            if (! $committee || ! $designation || ! $designation->is_active) {
                continue;
            }

            if (! $designation->permissions->contains('code', $permissionCode)) {
                continue;
            }

            if ($designation->scope === DesignationScope::CENTRAL) {
                // A central designation is organization-wide. The committee may
                // optionally be associated with a headquarters unit for
                // administrative purposes; that must not narrow its authority.
                return true;
            }

            if (
                $designation->scope === DesignationScope::UNIT
                && $committee->unit_id !== null
                && $context->unitId !== null
                && $committee->unit_id === $context->unitId
            ) {
                return true;
            }
        }

        return false;
    }

    private function permissionModuleIsEnabled(int $organizationId, string $module): bool
    {
        $moduleName = strtolower(trim($module));
        $cacheKey = $organizationId . ':' . $moduleName;

        // Core and Member are required modules for every organization.
        if (in_array($moduleName, ['core', 'member'], true)) {
            return true;
        }

        if (! array_key_exists($cacheKey, $this->moduleEnabledCache)) {
            $this->moduleEnabledCache[$cacheKey] = OrganizationModule::query()
                ->where('organization_id', $organizationId)
                ->whereRaw('LOWER(module) = ?', [$moduleName])
                ->where('is_enabled', true)
                ->exists();
        }

        return $this->moduleEnabledCache[$cacheKey];
    }
}
