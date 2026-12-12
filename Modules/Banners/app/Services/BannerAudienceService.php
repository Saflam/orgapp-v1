<?php

namespace Modules\Banners\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Banners\Models\Banner;
use Modules\Banners\Models\BannerAudience;
use Modules\Banners\Models\BannerAudienceSnapshot;

class BannerAudienceService
{
    public function __construct(
        private readonly BannerAudienceProviderRegistry $providers,
        private readonly OrganizationModuleService $modules,
    ) {}

    /** @param array<int, array{provider:string,type:string,id?:int|null}> $targets */
    public function replaceTargets(Banner $banner, Organization $organization, array $targets): void
    {
        if ($banner->visibility?->value === 'public') {
            if ($targets !== []) {
                throw ValidationException::withMessages([
                    'audiences' => 'Public banner cannot have restricted audience targets.',
                ]);
            }

            $banner->audiences()->delete();
            return;
        }

        if ($targets === []) {
            throw ValidationException::withMessages([
                'audiences' => 'Restricted banner must have at least one audience.',
            ]);
        }

        $normalized = [];

        foreach ($targets as $target) {
            $provider = $this->providers->get($target['provider']);
            $requiredModule = $provider->requiredModule();
            if ($requiredModule !== null && ! $this->modules->isEnabled($organization, $requiredModule)) {
                throw ValidationException::withMessages(['audiences' => "The [{$requiredModule}] module is not enabled for this organization."]);
            }
            $type = $target['type'];
            $id = isset($target['id']) ? (int) $target['id'] : null;

            if (! in_array($type, $provider->audienceTypes(), true)) {
                throw ValidationException::withMessages([
                    'audiences' => "Audience type [{$type}] is not supported by [{$target['provider']}].",
                ]);
            }

            $provider->validateTarget($organization, $type, $id);
            $normalized[$target['provider'].'|'.$type.'|'.($id ?? 'all')] = [
                'provider' => $target['provider'],
                'audience_type' => $type,
                'audience_id' => $id,
                'audience_key' => $target['provider'].'|'.$type.'|'.($id ?? 'all'),
            ];
        }

        $banner->audiences()->delete();
        foreach ($normalized as $target) {
            $banner->audiences()->create($target);
        }
    }

    public function snapshot(Banner $banner, Organization $organization, CarbonInterface $publishedAt): void
    {
        $banner->loadMissing('audiences');

        if ($banner->visibility?->value === 'public') {
            // Keep prior restricted-audience snapshots in case this item is
            // later unpublished and restricted again. Public visibility itself
            // grants access without consulting these snapshots.
            return;
        }

        if ($banner->audiences->isEmpty()) {
            throw ValidationException::withMessages([
                'audiences' => 'Restricted banner must have at least one audience before publication.',
            ]);
        }

        $eligible = [];

        foreach ($banner->audiences as $audience) {
            $provider = $this->providers->get($audience->provider);
            // Existing audience definitions remain resolvable from retained
            // history even if their optional source module is later disabled.
            $userIds = $provider->eligibleUserIds(
                $organization,
                $audience->audience_type,
                $audience->audience_id,
                $publishedAt,
            );

            foreach ($userIds as $userId) {
                $eligible[(int) $userId]['user_id'] = (int) $userId;
                $eligible[(int) $userId]['matched_audiences'][] = [
                    'provider' => $audience->provider,
                    'type' => $audience->audience_type,
                    'id' => $audience->audience_id,
                ];
            }
        }

        // Preserve previously captured users. Re-publication or an audience
        // edit must not revoke historical access already granted.
        foreach ($eligible as $snapshot) {
            $existing = BannerAudienceSnapshot::query()
                ->where('banner_id', $banner->id)
                ->where('user_id', $snapshot['user_id'])
                ->first();

            if ($existing) {
                $existing->update([
                    'matched_audiences' => array_values(array_unique(
                        [...($existing->matched_audiences ?? []), ...$snapshot['matched_audiences']],
                        SORT_REGULAR,
                    )),
                ]);
                continue;
            }

            BannerAudienceSnapshot::query()->create([
                'banner_id' => $banner->id,
                'user_id' => $snapshot['user_id'],
                'matched_audiences' => $snapshot['matched_audiences'],
                'captured_at' => $publishedAt,
            ]);
        }
    }

    public function canView(Banner $banner, ?int $userId): bool
    {
        if ($banner->visibility?->value === 'public') {
            return true;
        }

        if (! $userId) {
            return false;
        }

        // Organization access remains current; member/unit/group eligibility is
        // frozen at publication so later transfers do not erase historical access.
        return DB::table('organization_memberships')
            ->where('organization_id', $banner->organization_id)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists()
            && $banner->audienceSnapshots()
                ->where('user_id', $userId)
                ->exists();
    }
}
