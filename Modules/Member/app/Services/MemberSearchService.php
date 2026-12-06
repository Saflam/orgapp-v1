<?php

namespace Modules\Member\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\Member\Models\Member;

class MemberSearchService
{
    /**
     * Search active organization member records for compact autocomplete results.
     * Results intentionally contain only the fields required by member pickers.
     */
    public function search(int $organizationId, string $term, int $limit = 10): Collection
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return new Collection();
        }

        $query = Member::query()
            ->where('organization_id', $organizationId)
            ->whereHas('user.organizationMemberships', function ($membership) use ($organizationId): void {
                $membership->where('organization_id', $organizationId)
                    ->where('status', 'active');
            })
            ->select(['id', 'organization_id', 'user_id', 'unit_id', 'membership_number'])
            ->with([
                'user:id,name,email,phone',
                'unit:id,name',
            ]);

        if (preg_match('/^\\d{1,4}$/', $term) === 1) {
            $sequence = str_pad($term, 4, '0', STR_PAD_LEFT);
            $query->where(function ($members) use ($term, $sequence): void {
                $members->where('membership_number', $term)
                    ->orWhere('membership_number', $sequence)
                    ->orWhere('membership_number', 'like', '%-' . $sequence);
            });
        } elseif (preg_match('/^[A-Za-z]+-\\d{4}$/', $term) === 1) {
            $query->where('membership_number', $term);
        } else {
            $query->where(function ($members) use ($term): void {
                $members->where('membership_number', 'like', '%' . $term . '%')
                    ->orWhereHas('user', function ($user) use ($term): void {
                        $user->where('name', 'like', '%' . $term . '%')
                            ->orWhere('email', 'like', '%' . $term . '%')
                            ->orWhere('phone', 'like', '%' . $term . '%');
                    });
            });
        }

        return $query
            ->orderBy('membership_number')
            ->limit(max(1, min($limit, 20)))
            ->get();
    }

    public function toSuggestion(Member $member): array
    {
        return [
            'id' => (int) $member->id,
            'user_id' => (int) $member->user_id,
            'name' => $member->user?->name,
            'email' => $member->user?->email,
            'phone' => $member->user?->phone,
            'membership_number' => $member->membership_number,
            'unit' => $member->unit?->name,
            'photo_url' => $member->user?->getFirstMedia('profile-photo')
                ? route('member.search.photo', ['member' => $member->id])
                : null,
        ];
    }
}
