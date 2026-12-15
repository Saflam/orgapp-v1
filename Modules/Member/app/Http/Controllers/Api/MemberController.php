<?php

namespace Modules\Member\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Modules\Core\Models\Organization;
use Modules\Member\Http\Requests\StoreMemberRequest;
use Modules\Member\Http\Requests\UpdateMemberProfileRequest;
use Modules\Member\Http\Requests\UpdateMemberRequest;
use Modules\Member\Models\Member;
use Modules\Member\Services\MemberProfileService;
use Modules\Member\Services\MemberService;
use Modules\Member\Services\MemberSearchService;
use Modules\Member\Transformers\MemberProfileResource;
use Modules\Member\Transformers\MemberResource;

class MemberController extends Controller
{
    public function __construct(
        private readonly MemberService $memberService,
        private readonly MemberProfileService $memberProfileService,
    ) {
    }

    public function index(
        Request $request,
        Organization $organization,
    ): JsonResponse {
        $search = trim((string) $request->query('search', ''));

        $query = Member::query()
            ->where('organization_id', $organization->id)
            ->with([
                'organization:id,name,settings',
                'user.details',
                'unit',
            ]);

        if ($search !== '') {
            $query->where(function ($members) use ($search): void {
                app(\Modules\Member\Services\MembershipNumberSearchService::class)
                    ->apply($members, $search, 'membership_number');

                $pattern = '%'.mb_strtolower($search).'%';
                $members->orWhereHas('user', function ($user) use ($pattern): void {
                    $user->whereRaw('LOWER(name) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(phone) LIKE ?', [$pattern]);
                });
            });
        }

        $members = $query
            ->orderBy('membership_number')
            ->get();

        return response()->json([
            'data' => MemberResource::collection($members),
        ]);
    }

    public function search(
        Request $request,
        Organization $organization,
        MemberSearchService $searchService,
    ): JsonResponse {
        $validated = $request->validate([
            'search' => ['required', 'string', 'min:1', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);

        $members = $searchService->search(
            (int) $organization->id,
            $validated['search'],
            (int) ($validated['limit'] ?? 10),
        );

        return response()->json([
            'data' => $members->map(fn (Member $member) => $searchService->toSuggestion($member))->values(),
        ]);
    }

    public function store(
        StoreMemberRequest $request,
        Organization $organization,
    ): JsonResponse {
        $member = $this->memberService->create([
            ...$request->validated(),
            'organization_id' => $organization->id,
        ]);

        $member->load([
            'user.details',
            'unit',
        ]);

        return (new MemberResource($member))
            ->response()
            ->setStatusCode(201);
    }

    public function show(
        Organization $organization,
        Member $member,
    ): MemberResource {
        $this->ensureMemberBelongsToOrganization(
            $organization,
            $member
        );

        $member->load([
            'user.details',
            'unit',
        ]);

        return new MemberResource($member);
    }

    public function update(
        UpdateMemberRequest $request,
        Organization $organization,
        Member $member,
    ): MemberResource {
        $this->ensureMemberBelongsToOrganization(
            $organization,
            $member
        );

        $member = $this->memberService->update(
            member: $member,
            data: $request->validated(),
        );

        $member->load([
            'user.details',
            'unit',
        ]);

        return new MemberResource($member);
    }

    public function profile(
        Request $request,
        Organization $organization,
    ): MemberProfileResource {
        $member = $this->memberProfileService->findForOrganization(
            organizationId: $organization->id,
            userId: $request->user()->id,
        );

        return new MemberProfileResource($member);
    }

    public function updateProfile(
        UpdateMemberProfileRequest $request,
        Organization $organization,
    ): MemberProfileResource {
        $member = $this->memberProfileService->findForOrganization(
            organizationId: $organization->id,
            userId: $request->user()->id,
        );

        $member = $this->memberProfileService->update(
            member: $member,
            data: $request->validated(),
        );

        return new MemberProfileResource($member);
    }

    private function ensureMemberBelongsToOrganization(
        Organization $organization,
        Member $member,
    ): void {
        if ($member->organization_id !== $organization->id) {
            abort(404);
        }
    }
}