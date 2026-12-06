<?php

namespace Modules\Events\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventAudienceMemberOverride;
use Modules\Events\Models\EventAudienceSelection;
use Modules\Events\Services\EventAudienceService;
use Modules\Events\Services\EventParticipantService;
use Modules\Member\Services\MemberSearchService;

class EventAudienceController extends Controller
{
    public function __construct(
        private readonly EventAudienceService $audiences,
        private readonly EventParticipantService $participants,
        private readonly MemberSearchService $memberSearch,
    ) {}

    public function members(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $organization = $this->organization();
        $members = $this->memberSearch->search(
            (int) $organization->id,
            $validated['search'],
            10,
        );

        return response()->json([
            'data' => $members->map(fn ($member) => $this->memberSearch->toSuggestion($member))->values(),
        ]);
    }

    public function show(int $event): JsonResponse
    {
        $organization = $this->organization();
        $record = $this->event($organization, $event);
        $selections = EventAudienceSelection::query()->where('organization_id', $organization->id)->where('event_id', $record->id)->get();
        $overrides = EventAudienceMemberOverride::query()->with('member.user:id,name,email')->where('organization_id', $organization->id)->where('event_id', $record->id)->get();
        return response()->json(['data' => [
            'selections' => $selections,
            'includes' => $overrides->where('action', 'include')->values(),
            'excludes' => $overrides->where('action', 'exclude')->values(),
            'eligible_count' => $this->audiences->eligibleMembers($organization, $record)->count(),
            'committee_enabled' => $this->audiences->committeeEnabled($organization),
        ]]);
    }

    public function options(): JsonResponse
    {
        $organization = $this->organization();
        $units = DB::table('units')->where('organization_id', $organization->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $committeeEnabled = $this->audiences->committeeEnabled($organization);
        $committees = $committeeEnabled ? DB::table('committees')->where('organization_id', $organization->id)->where('status', 'active')->whereNotNull('unit_id')->orderBy('name')->get(['id', 'name', 'unit_id']) : collect();
        $designations = $committeeEnabled ? DB::table('designations')->where('organization_id', $organization->id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name']) : collect();
        return response()->json(['data' => compact('units', 'committees', 'designations', 'committeeEnabled')]);
    }

    public function update(Request $request, int $event): JsonResponse
    {
        $organization = $this->organization();
        $record = $this->event($organization, $event);
        $data = $request->validate([
            'selections' => ['present', 'array', 'max:30'],
            'selections.*.audience_type' => ['required', 'string', 'max:50'],
            'selections.*.selection_id' => ['nullable', 'integer', 'min:1'],
            'selections.*.configuration' => ['nullable', 'array'],
            'include_member_ids' => ['present', 'array', 'max:1000'],
            'include_member_ids.*' => ['integer', 'min:1'],
            'exclude_member_ids' => ['present', 'array', 'max:1000'],
            'exclude_member_ids.*' => ['integer', 'min:1'],
        ]);
        $this->audiences->save($organization, $record, $data['selections'], $data['include_member_ids'], $data['exclude_member_ids'], (int) $request->user()->getAuthIdentifier());
        return $this->show($event);
    }

    public function invite(Request $request, int $event): JsonResponse
    {
        $organization = $this->organization();
        $record = $this->event($organization, $event);
        $data = $request->validate(['limit' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $members = $this->audiences->eligibleMembers($organization, $record)->with('user')->orderBy('id')->limit($data['limit'] ?? 500)->get();
        $created = 0;
        $skipped = [];
        foreach ($members as $member) {
            try {
                $this->participants->invite($organization, $record, (int) $request->user()->getAuthIdentifier(), ['participant_type' => 'member', 'member_id' => $member->id]);
                $created++;
            } catch (ValidationException $exception) {
                $skipped[] = ['member_id' => $member->id, 'reason' => collect($exception->errors())->flatten()->first()];
            }
        }
        return response()->json(['data' => ['invited' => $created, 'skipped' => $skipped, 'processed' => $members->count()]], 200);
    }

    private function event(Organization $organization, int $event): Event
    {
        return Event::query()->where('organization_id', $organization->id)->findOrFail($event);
    }

    private function organization(): Organization
    {
        $organization = app(CurrentOrganization::class)->get();
        if (! $organization instanceof Organization) throw ValidationException::withMessages(['organization' => 'The selected organization is invalid.']);
        return $organization;
    }
}
