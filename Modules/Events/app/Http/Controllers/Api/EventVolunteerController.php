<?php

namespace Modules\Events\Http\Controllers\Api;

use App\Models\OrganizationMembership;
use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventVolunteer;

class EventVolunteerController extends Controller
{
    public function index(Request $request, int $event): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $organization = $this->organization();
        $record = $this->eventQuery($organization)->findOrFail($event);

        $volunteers = EventVolunteer::query()
            ->with(['user:id,name,email', 'assigner:id,name,email', 'revoker:id,name,email'])
            ->where('organization_id', $organization->id)
            ->where('event_id', $record->id)
            ->where('status', 'active')
            ->orderByDesc('assigned_at')
            ->paginate((int) ($validated['per_page'] ?? 15));

        return response()->json($volunteers);
    }

    public function store(Request $request, int $event): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'min:1', 'exists:users,id'],
        ]);

        $organization = $this->organization();
        $userId = (int) $validated['user_id'];

        $volunteer = DB::transaction(function () use ($organization, $event, $userId, $request): EventVolunteer {
            // Serialize assignment/revocation with attendance scans for this event.
            $record = $this->eventQuery($organization)
                ->lockForUpdate()
                ->findOrFail($event);

            if (in_array($record->status?->value ?? $record->status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages(['event' => 'Volunteers cannot be assigned after an event is completed or cancelled.']);
            }

            $membership = OrganizationMembership::query()
                ->where('organization_id', $organization->id)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if (! $membership) {
                throw ValidationException::withMessages([
                    'user_id' => 'The volunteer must have an active membership in this organization.',
                ]);
            }

            $existing = EventVolunteer::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $record->id)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            return EventVolunteer::query()->create([
                'organization_id' => $organization->id,
                'event_id' => $record->id,
                'user_id' => $userId,
                'assigned_by' => (int) $request->user()->getAuthIdentifier(),
                'status' => 'active',
                'assigned_at' => now(),
            ]);
        });

        return response()->json(['data' => $volunteer->load('user:id,name,email')], $volunteer->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $event, int $user): JsonResponse
    {
        $organization = $this->organization();

        $volunteer = DB::transaction(function () use ($organization, $event, $user, $request): EventVolunteer {
            $record = $this->eventQuery($organization)
                ->lockForUpdate()
                ->findOrFail($event);

            $volunteer = EventVolunteer::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $record->id)
                ->where('user_id', $user)
                ->where('status', 'active')
                ->latest('assigned_at')
                ->lockForUpdate()
                ->firstOrFail();

            $volunteer->status = 'revoked';
            $volunteer->revoked_by = (int) $request->user()->getAuthIdentifier();
            $volunteer->revoked_at = now();
            $volunteer->save();

            return $volunteer;
        });

        return response()->json(['data' => $volunteer->refresh()->load('user:id,name,email')]);
    }

    private function eventQuery(Organization $organization)
    {
        return Event::query()->where('organization_id', $organization->id);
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
