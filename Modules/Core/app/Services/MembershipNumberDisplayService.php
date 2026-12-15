<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;

/**
 * Stores the organization's permanent membership-number mode and formats IDs
 * for display. The stored membership number is never rewritten.
 */
class MembershipNumberDisplayService
{
    public const SETTING_KEY = 'membership_number_display';

    public function showPrefix(Organization $organization): bool
    {
        return (bool) data_get($organization->settings, self::SETTING_KEY.'.show_prefix', true);
    }

    public function isLocked(Organization $organization): bool
    {
        $settings = (array) data_get($organization->settings, self::SETTING_KEY, []);

        // Treat the earlier show_prefix-only setting as an already-selected
        // option so an upgrade cannot silently make it editable again.
        return (bool) ($settings['locked'] ?? false) || array_key_exists('show_prefix', $settings);
    }

    public function updateShowPrefix(Organization $organization, bool $showPrefix): Organization
    {
        return $this->configure($organization, $showPrefix);
    }

    public function configure(Organization $organization, bool $showPrefix): Organization
    {
        return DB::transaction(function () use ($organization, $showPrefix): Organization {
            $lockedOrganization = Organization::query()
                ->whereKey($organization->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->isLocked($lockedOrganization)) {
                throw ValidationException::withMessages([
                    'show_prefix' => 'The membership-number mode has already been selected and cannot be changed.',
                ]);
            }

            if (! $showPrefix && $this->hasExistingMembershipNumbers((int) $lockedOrganization->id)) {
                throw ValidationException::withMessages([
                    'show_prefix' => 'Choose hidden-prefix numbering before the organization issues its first membership number. Existing membership numbers may contain multiple prefix series.',
                ]);
            }

            $settings = $lockedOrganization->settings ?? [];
            $settings[self::SETTING_KEY] = [
                'show_prefix' => $showPrefix,
                'locked' => true,
                'locked_at' => now()->toIso8601String(),
                'locked_reason' => 'system_admin_selection',
            ];

            $lockedOrganization->forceFill(['settings' => $settings])->save();

            return $lockedOrganization->fresh();
        });
    }

    /** Lock the backward-compatible visible-prefix mode on first number issue. */
    public function lockDefaultOnFirstNumber(Organization $organization): Organization
    {
        $lockedOrganization = Organization::query()
            ->whereKey($organization->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($this->isLocked($lockedOrganization)) {
            return $lockedOrganization;
        }

        $settings = $lockedOrganization->settings ?? [];
        $settings[self::SETTING_KEY] = [
            'show_prefix' => true,
            'locked' => true,
            'locked_at' => now()->toIso8601String(),
            'locked_reason' => 'first_membership_number_issued',
        ];

        $lockedOrganization->forceFill(['settings' => $settings])->save();

        return $lockedOrganization->fresh();
    }

    public function format(Organization $organization, ?string $membershipNumber): ?string
    {
        if ($membershipNumber === null || trim($membershipNumber) === '') {
            return $membershipNumber;
        }

        if ($this->showPrefix($organization)) {
            return $membershipNumber;
        }

        $separator = strrpos($membershipNumber, '-');

        if ($separator === false) {
            return $membershipNumber;
        }

        return str_replace(',', '', substr($membershipNumber, $separator + 1));
    }

    private function hasExistingMembershipNumbers(int $organizationId): bool
    {
        if (! Schema::hasTable('members')) {
            return false;
        }

        return DB::table('members')
            ->where('organization_id', $organizationId)
            ->whereNotNull('membership_number')
            ->where('membership_number', '<>', '')
            ->exists();
    }
}
