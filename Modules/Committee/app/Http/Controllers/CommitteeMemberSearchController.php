<?php

namespace Modules\Committee\Http\Controllers;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Services\AuthorizationService;
use Modules\Member\Models\Member;
use Modules\Member\Services\MemberSearchService;

class CommitteeMemberSearchController
{
    public function __invoke(
        Request $request,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        MemberSearchService $memberSearch,
    ): JsonResponse {
        $organization = $currentOrganization->get();
        $context = new AuthorizationContext((int) $organization->id);
        $user = $request->user();
        abort_unless($user && (
            $authorization->can($user, 'committee.manage', $context)
            || $authorization->can($user, 'committee.memberships.manage', $context)
        ), 403);

        $validated = $request->validate([
            'search' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $members = $memberSearch->search(
            (int) $organization->id,
            $validated['search'],
            (int) ($validated['limit'] ?? 10),
        );

        return response()->json([
            'data' => $members->map(
                fn (Member $member): array => $memberSearch->toSuggestion($member)
            )->values(),
        ]);
    }
}
