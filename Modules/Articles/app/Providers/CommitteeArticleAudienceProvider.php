<?php

namespace Modules\Articles\Providers;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Articles\Contracts\ArticleAudienceProvider;

/** Optional integration. This provider has no PHP dependency on Committee classes. */
class CommitteeArticleAudienceProvider implements ArticleAudienceProvider
{
    public function providerKey(): string { return 'committee'; }

    public function requiredModule(): ?string { return 'Committee'; }

    public function audienceTypes(): array { return ['committee']; }

    public function validateTarget(Organization $organization, string $audienceType, ?int $audienceId): void
    {
        if ($audienceType === 'committee' && $audienceId !== null && Schema::hasTable('committees') && DB::table('committees')->where('id', $audienceId)->where('organization_id', $organization->id)->exists()) {
            return;
        }

        throw ValidationException::withMessages(['audiences' => 'The selected committee is unavailable for this organization.']);
    }

    public function eligibleUserIds(Organization $organization, string $audienceType, ?int $audienceId, CarbonInterface $publishedAt): array
    {
        if (! Schema::hasTable('committee_memberships')) {
            return [];
        }

        $date = $publishedAt->toDateString();

        return DB::table('committee_memberships')
            ->join('committee_terms', 'committee_terms.id', '=', 'committee_memberships.committee_term_id')
            ->join('committees', 'committees.id', '=', 'committee_terms.committee_id')
            ->join('members', 'members.id', '=', 'committee_memberships.member_id')
            ->join('memberships', 'memberships.member_id', '=', 'members.id')
            ->join('organization_memberships', function ($join): void {
                $join->on('organization_memberships.user_id', '=', 'members.user_id')
                    ->on('organization_memberships.organization_id', '=', 'members.organization_id');
            })
            ->where('committees.organization_id', $organization->id)
            ->where('committees.id', $audienceId)
            ->where('committee_memberships.status', 'active')
            ->where(function ($q) use ($date): void { $q->whereNull('committee_memberships.start_date')->orWhereDate('committee_memberships.start_date', '<=', $date); })
            ->where(function ($q) use ($date): void { $q->whereNull('committee_memberships.end_date')->orWhereDate('committee_memberships.end_date', '>=', $date); })
            ->whereDate('committee_terms.start_date', '<=', $date)
            ->where(function ($q) use ($date): void { $q->whereNull('committee_terms.end_date')->orWhereDate('committee_terms.end_date', '>=', $date); })
            ->where('memberships.status', 'active')
            ->whereDate('memberships.starts_at', '<=', $date)
            ->where(function ($q) use ($date): void { $q->whereNull('memberships.ends_at')->orWhereDate('memberships.ends_at', '>=', $date); })
            ->where('organization_memberships.status', 'active')
            ->distinct()
            ->pluck('members.user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
