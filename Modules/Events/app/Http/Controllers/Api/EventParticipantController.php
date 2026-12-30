<?php

namespace Modules\Events\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Http\Requests\Api\StoreEventParticipantRequest;
use Modules\Events\Models\Event;
use Modules\Events\Services\EventParticipantService;
use Modules\Events\Services\EventPassService;
use Modules\Events\Models\EventParticipant;

class EventParticipantController extends Controller
{
    public function __construct(
        private readonly EventParticipantService $participants,
        private readonly EventPassService $passes,
    ) {
    }

    public function index(Request $request, int $event): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $organization = $this->organization();
        $eventRecord = Event::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($event);

        $participants = $this->participants
            ->queryForOrganization($organization, $eventRecord)
            ->with([
                'member.user',
                'member.unit:id,name',
                'inviter',
                'inviteeType',
                'pass' => fn ($query) => $query->withCount('attendanceScans'),
                'pass.attendees:id,event_pass_id,name,category,status,entry_count',
            ])
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return response()->json($participants);
    }

    public function store(StoreEventParticipantRequest $request, int $event): JsonResponse
    {
        $organization = $this->organization();
        $eventRecord = Event::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($event);

        $participant = $this->participants->invite(
            $organization,
            $eventRecord,
            (int) $request->user()->getAuthIdentifier(),
            $request->validated(),
        );

        return response()->json(['data' => $participant], 201);
    }

    public function sendInvitation(Request $request, int $event, int $participant): JsonResponse
    {
        $organization = $this->organization();
        $eventRecord = Event::query()->where('organization_id', $organization->id)->findOrFail($event);
        $participantRecord = EventParticipant::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $eventRecord->id)
            ->findOrFail($participant);

        $pass = $this->passes->sendInvitationEmail(
            $organization,
            $eventRecord,
            $participantRecord,
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json(['data' => [
            'participant_id' => $participantRecord->id,
            'pass_id' => $pass->id,
            'notification_status' => $pass->notification_delivery_status,
        ]], 202);
    }

    public function sendBulkInvitations(Request $request, int $event): JsonResponse
    {
        $validated = $request->validate([
            'participant_ids' => ['required', 'array', 'min:1', 'max:100'],
            'participant_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);

        $organization = $this->organization();
        $eventRecord = Event::query()->where('organization_id', $organization->id)->findOrFail($event);
        $results = [];

        foreach ($validated['participant_ids'] as $participantId) {
            $participant = EventParticipant::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $eventRecord->id)
                ->find($participantId);

            if (! $participant) {
                $results[] = ['participant_id' => $participantId, 'status' => 'failed', 'message' => 'Invitee was not found for this event.'];
                continue;
            }

            try {
                $pass = $this->passes->sendInvitationEmail(
                    $organization,
                    $eventRecord,
                    $participant,
                    (int) $request->user()->getAuthIdentifier(),
                );
                $results[] = ['participant_id' => $participant->id, 'status' => $pass->notification_delivery_status, 'pass_id' => $pass->id];
            } catch (ValidationException $exception) {
                $results[] = ['participant_id' => $participant->id, 'status' => 'failed', 'message' => collect($exception->errors())->flatten()->first()];
            }
        }

        $queued = collect($results)->whereIn('status', ['queued', 'sending'])->count();
        $failed = collect($results)->where('status', 'failed')->count();
        $suppressed = collect($results)->where('status', 'not_requested')->count();

        return response()->json(['data' => [
            'queued' => $queued,
            'failed' => $failed,
            'suppressed' => $suppressed,
            'results' => $results,
        ]], 202);
    }

    public function noShow(int $event, int $participant): JsonResponse
    {
        $organization = $this->organization();
        $eventRecord = Event::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($event);
        $participantRecord = \Modules\Events\Models\EventParticipant::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $eventRecord->id)
            ->findOrFail($participant);

        $updated = $this->participants->markNoShow($organization, $eventRecord, $participantRecord);

        return response()->json(['data' => $updated]);
    }

    public function cancel(int $event, int $participant): JsonResponse
    {
        $organization = $this->organization();
        $eventRecord = Event::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($event);
        $participantRecord = \Modules\Events\Models\EventParticipant::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $eventRecord->id)
            ->findOrFail($participant);

        $cancelled = $this->participants->cancel($organization, $eventRecord, $participantRecord);

        return response()->json(['data' => $cancelled]);
    }

    private function organization(): Organization
    {
        $organization = app(CurrentOrganization::class)->get();

        if (! $organization instanceof Organization) {
            throw ValidationException::withMessages([
                'organization' => 'The selected organization is invalid.',
            ]);
        }

        return $organization;
    }
}
