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
            ->whereNotNull('membership_number')
            ->whereRaw("TRIM(membership_number) <> ''")
            ->whereHas('memberships', function ($membership): void {
                $membership->where('status', 'active');
            })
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
            // Do not depend on the database column collation for case handling.
            // Local SQLite and production MySQL may have different LIKE semantics.
            $query->whereRaw('LOWER(membership_number) = ?', [mb_strtolower($term)]);
        } else {
            $searchTerm = mb_strtolower($term);

            $query->where(function ($members) use ($searchTerm): void {
                $pattern = '%' . $searchTerm . '%';

                $members->whereRaw('LOWER(membership_number) LIKE ?', [$pattern])
                    ->orWhereHas('user', function ($user) use ($pattern): void {
                        $user->whereRaw('LOWER(name) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$pattern])
                            ->orWhereRaw('LOWER(phone) LIKE ?', [$pattern]);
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
