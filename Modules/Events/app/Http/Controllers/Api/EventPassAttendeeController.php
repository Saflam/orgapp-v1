<?php

namespace Modules\Events\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventPass;
use Modules\Events\Models\EventPassAttendee;
use Modules\Events\Enums\EventStatus;

class EventPassAttendeeController extends Controller
{
    public function index(int $event, int $pass): JsonResponse
    {
        [$organization, $eventRecord, $passRecord] = $this->resolvePass($event, $pass);

        return response()->json([
            'data' => [
                'pass' => [
                    'id' => $passRecord->id,
                    'status' => $passRecord->status,
                    'capacity' => $passRecord->capacity,
                    'current_inside' => $passRecord->current_inside,
                    'roster_locked' => (int) $passRecord->current_inside > 0 || $passRecord->attendanceScans()->exists(),
                ],
                'attendees' => $passRecord->attendees()->orderBy('id')->get()->map(fn (EventPassAttendee $attendee): array => [
                    'id' => $attendee->id,
                    'name' => $attendee->name,
                    'email' => $attendee->email,
                    'category' => $attendee->category,
                    'status' => $attendee->status,
                    'entry_count' => $attendee->entry_count,
                    'first_entered_at' => $attendee->first_entered_at,
                    'last_entered_at' => $attendee->last_entered_at,
                    'last_exited_at' => $attendee->last_exited_at,
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, int $event, int $pass, int $attendee): JsonResponse
    {
        [, , $passRecord] = $this->resolvePass($event, $pass);
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'email' => [
                'nullable', 'email', 'max:254',
                Rule::unique('event_pass_attendees', 'email')
                    ->where(fn ($query) => $query->where('event_pass_id', $passRecord->id))
                    ->ignore($attendee),
            ],
            'category' => ['required', 'string', Rule::in(['member', 'guest', 'vip', 'volunteer', 'other'])],
        ]);

        $updated = DB::transaction(function () use ($passRecord, $attendee, $validated) {
            $lockedEvent = Event::query()->whereKey($passRecord->event_id)->lockForUpdate()->firstOrFail();
            if ($lockedEvent->status === EventStatus::Completed) {
                throw ValidationException::withMessages(['event' => 'Pass attendee rosters are locked because this event has been completed.']);
            }
            $lockedPass = EventPass::query()->whereKey($passRecord->id)->lockForUpdate()->firstOrFail();
            if ($lockedPass->status !== 'active' || (int) $lockedPass->current_inside > 0 || $lockedPass->attendanceScans()->exists()) {
                throw ValidationException::withMessages(['attendee' => 'The roster cannot be edited after attendance scanning begins or when the pass is inactive.']);
            }

            $record = EventPassAttendee::query()
                ->where('organization_id', $lockedPass->organization_id)
                ->where('event_id', $lockedPass->event_id)
                ->where('event_pass_id', $lockedPass->id)
                ->findOrFail($attendee);
            $record->update($validated);

            return $record->refresh();
        });

        return response()->json(['data' => [
            'id' => $updated->id,
            'name' => $updated->name,
            'email' => $updated->email,
            'category' => $updated->category,
            'status' => $updated->status,
        ]]);
    }

    public function destroy(int $event, int $pass, int $attendee): JsonResponse
    {
        [, , $passRecord] = $this->resolvePass($event, $pass);

        DB::transaction(function () use ($passRecord, $attendee): void {
            $lockedEvent = Event::query()->whereKey($passRecord->event_id)->lockForUpdate()->firstOrFail();
            if ($lockedEvent->status === EventStatus::Completed) {
                throw ValidationException::withMessages(['event' => 'Pass attendee rosters are locked because this event has been completed.']);
            }
            $lockedPass = EventPass::query()->whereKey($passRecord->id)->lockForUpdate()->firstOrFail();
            if ($lockedPass->status !== 'active' || (int) $lockedPass->current_inside > 0 || $lockedPass->attendanceScans()->exists()) {
                throw ValidationException::withMessages(['attendee' => 'The roster cannot be changed after attendance scanning begins or when the pass is inactive.']);
            }

            $record = EventPassAttendee::query()
                ->where('organization_id', $lockedPass->organization_id)
                ->where('event_id', $lockedPass->event_id)
                ->where('event_pass_id', $lockedPass->id)
                ->findOrFail($attendee);
            $record->delete();
        });

        return response()->json(['message' => 'Attendee removed from the pass.']);
    }

    public function store(Request $request, int $event, int $pass): JsonResponse
    {
        $validated = $request->validate([
            'attendees' => ['required', 'array', 'min:1', 'max:100'],
            'attendees.*.name' => ['required', 'string', 'max:200'],
            'attendees.*.email' => ['nullable', 'email', 'max:254', 'distinct:ignore_case'],
            'attendees.*.category' => ['sometimes', 'string', Rule::in(['member', 'guest', 'vip', 'volunteer', 'other'])],
        ]);

        $organization = app(CurrentOrganization::class)->get();
        if (! $organization instanceof Organization) {
            throw ValidationException::withMessages(['organization' => 'The selected organization is invalid.']);
        }

        $eventRecord = Event::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($event);

        $records = DB::transaction(function () use ($organization, $eventRecord, $pass, $validated, $request) {
            $lockedEvent = Event::query()->whereKey($eventRecord->id)->lockForUpdate()->firstOrFail();
            if ($lockedEvent->status === EventStatus::Completed) {
                throw ValidationException::withMessages(['event' => 'Pass attendee rosters are locked because this event has been completed.']);
            }
            $passRecord = EventPass::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $eventRecord->id)
                ->whereKey($pass)
                ->lockForUpdate()
                ->firstOrFail();

            if ($passRecord->status !== 'active') {
                throw ValidationException::withMessages(['pass' => 'Attendees can only be added to an active pass.']);
            }

            if ($passRecord->current_inside > 0 || $passRecord->attendanceScans()->exists()) {
                throw ValidationException::withMessages(['attendees' => 'The attendee roster cannot be changed after attendance scanning begins.']);
            }

            $existing = $passRecord->attendees()->count();
            if ($existing + count($validated['attendees']) > $passRecord->capacity) {
                throw ValidationException::withMessages(['attendees' => 'The attendee roster cannot exceed the pass capacity.']);
            }

            $created = [];
            foreach ($validated['attendees'] as $data) {
                $created[] = EventPassAttendee::query()->create([
                    'organization_id' => $organization->id,
                    'event_id' => $eventRecord->id,
                    'event_pass_id' => $passRecord->id,
                    'name' => $data['name'],
                    'email' => $data['email'] ?? null,
                    'category' => $data['category'] ?? 'guest',
                    'status' => 'outside',
                    'created_by' => $request->user()->getAuthIdentifier(),
                ]);
            }

            return $created;
        });

        return response()->json([
            'data' => array_map(fn (EventPassAttendee $attendee): array => [
                'id' => $attendee->id,
                'name' => $attendee->name,
                'email' => $attendee->email,
                'category' => $attendee->category,
                'status' => $attendee->status,
            ], $records),
        ], 201);
    }

    /** @return array{0: Organization, 1: Event, 2: EventPass} */
    private function resolvePass(int $event, int $pass): array
    {
        $organization = app(CurrentOrganization::class)->get();
        if (! $organization instanceof Organization) {
            throw ValidationException::withMessages(['organization' => 'The selected organization is invalid.']);
        }

        $eventRecord = Event::query()->where('organization_id', $organization->id)->findOrFail($event);
        $passRecord = EventPass::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $eventRecord->id)
            ->findOrFail($pass);

        return [$organization, $eventRecord, $passRecord];
    }
}
