<?php

namespace Modules\Articles\Providers;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Articles\Contracts\ArticleAudienceProvider;

class MemberArticleAudienceProvider implements ArticleAudienceProvider
{
    public function providerKey(): string { return 'member'; }

    public function requiredModule(): ?string { return 'Member'; }

    public function audienceTypes(): array { return ['all_members', 'unit']; }

    public function validateTarget(Organization $organization, string $audienceType, ?int $audienceId): void
    {
        if ($audienceType === 'all_members' && $audienceId === null) {
            return;
        }

        if ($audienceType === 'unit' && $audienceId !== null && DB::table('units')->where('id', $audienceId)->where('organization_id', $organization->id)->exists()) {
            return;
        }

        throw ValidationException::withMessages(['audiences' => 'The selected Member audience does not belong to this organization or is invalid.']);
    }

    public function eligibleUserIds(Organization $organization, string $audienceType, ?int $audienceId, CarbonInterface $publishedAt): array
    {
        $at = $publishedAt->toDateTimeString();
        $date = $publishedAt->toDateString();

        $query = DB::table('members')
            ->join('memberships', 'memberships.member_id', '=', 'members.id')
            ->join('organization_memberships', function ($join): void {
                $join->on('organization_memberships.user_id', '=', 'members.user_id')
                    ->on('organization_memberships.organization_id', '=', 'members.organization_id');
            })
            ->where('members.organization_id', $organization->id)
            ->where('organization_memberships.status', 'active')
            ->where('memberships.status', 'active')
            ->whereDate('memberships.starts_at', '<=', $date)
            ->where(function ($q) use ($date): void {
                $q->whereNull('memberships.ends_at')->orWhereDate('memberships.ends_at', '>=', $date);
            });

        if ($audienceType === 'unit') {
            $query->join('member_unit_histories', function ($join) use ($audienceId, $at): void {
                $join->on('member_unit_histories.member_id', '=', 'members.id')
                    ->where('member_unit_histories.unit_id', '=', $audienceId)
                    ->where('member_unit_histories.started_at', '<=', $at)
                    ->where(function ($history) use ($at): void {
                        $history->whereNull('member_unit_histories.ended_at')
                            ->orWhere('member_unit_histories.ended_at', '>', $at);
                    });
            });
        }

        return $query->distinct()->pluck('members.user_id')->map(fn ($id) => (int) $id)->all();
    }
}
