<?php

namespace Modules\Articles\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Articles\Models\Article;
use Modules\Articles\Models\ArticleAudience;
use Modules\Articles\Models\ArticleAudienceSnapshot;

class ArticleAudienceService
{
    public function __construct(
        private readonly ArticleAudienceProviderRegistry $providers,
        private readonly OrganizationModuleService $modules,
    ) {}

    /** @param array<int, array{provider:string,type:string,id?:int|null}> $targets */
    public function replaceTargets(Article $article, Organization $organization, array $targets): void
    {
        if ($article->visibility?->value === 'public') {
            if ($targets !== []) {
                throw ValidationException::withMessages([
                    'audiences' => 'Public article cannot have restricted audience targets.',
                ]);
            }

            $article->audiences()->delete();
            return;
        }

        if ($targets === []) {
            throw ValidationException::withMessages([
                'audiences' => 'Restricted article must have at least one audience.',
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

        $article->audiences()->delete();
        foreach ($normalized as $target) {
            $article->audiences()->create($target);
        }
    }

    public function snapshot(Article $article, Organization $organization, CarbonInterface $publishedAt): void
    {
        $article->loadMissing('audiences');

        if ($article->visibility?->value === 'public') {
            // Keep prior restricted-audience snapshots in case this item is
            // later unpublished and restricted again. Public visibility itself
            // grants access without consulting these snapshots.
            return;
        }

        if ($article->audiences->isEmpty()) {
            throw ValidationException::withMessages([
                'audiences' => 'Restricted article must have at least one audience before publication.',
            ]);
        }

        $eligible = [];

        foreach ($article->audiences as $audience) {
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
            $existing = ArticleAudienceSnapshot::query()
                ->where('article_id', $article->id)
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

            ArticleAudienceSnapshot::query()->create([
                'article_id' => $article->id,
                'user_id' => $snapshot['user_id'],
                'matched_audiences' => $snapshot['matched_audiences'],
                'captured_at' => $publishedAt,
            ]);
        }
    }

    public function canView(Article $article, ?int $userId): bool
    {
        if ($article->visibility?->value === 'public') {
            return true;
        }

        if (! $userId) {
            return false;
        }

        // Organization access remains current; member/unit/group eligibility is
        // frozen at publication so later transfers do not erase historical access.
        return DB::table('organization_memberships')
            ->where('organization_id', $article->organization_id)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists()
            && $article->audienceSnapshots()
                ->where('user_id', $userId)
                ->exists();
    }
}
