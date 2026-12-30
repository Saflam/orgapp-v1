<?php

namespace Modules\Events\Services;

use App\Support\Mail\EmailDeliveryPolicy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Enums\EventStatus;
use Modules\Events\Enums\EventVisibility;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventParticipant;
use Modules\Events\Models\EventInviteeType;
use Modules\Events\Notifications\EventLifecycleNotification;
use Modules\Member\Models\Member;

class EventParticipantService
{
    public function __construct(
        private readonly EmailDeliveryPolicy $emailDeliveryPolicy,
    )
    {
    }

    public function queryForOrganization(Organization $organization, Event $event): Builder
    {
        $this->assertEventBelongsToOrganization($event, $organization);

        return EventParticipant::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id);
    }

    public function invite(
        Organization $organization,
        Event $event,
        int $inviterId,
        array $data
    ): EventParticipant {
        $this->assertEventBelongsToOrganization($event, $organization);

        if ($event->status !== EventStatus::Published) {
            throw ValidationException::withMessages([
                'event' => 'Participants can only be invited to published events.',
            ]);
        }

        if ($event->visibility !== EventVisibility::Restricted) {
            throw ValidationException::withMessages([
                'event' => 'Manual invitations are only available for restricted events.',
            ]);
        }

        $participant = DB::transaction(function () use ($organization, $event, $inviterId, $data): EventParticipant {
            $lockedEvent = Event::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($event->id);
            $this->assertRegistrationOpen($lockedEvent);
            $this->assertRegistrationCapacity($lockedEvent);
            $member = null;

            if ($data['participant_type'] === 'member') {
                $member = Member::query()
                    ->where('id', $data['member_id'])
                    ->where('organization_id', $organization->id)
                    ->first();

                if (! $member) {
                    throw ValidationException::withMessages([
                        'member_id' => 'The selected member does not belong to this organization.',
                    ]);
                }

                $alreadyInvited = EventParticipant::query()
                    ->where('event_id', $event->id)
                    ->where('member_id', $member->id)
                    ->exists();

                if ($alreadyInvited) {
                    throw ValidationException::withMessages([
                        'member_id' => 'This member is already registered or invited to the event.',
                    ]);
                }
            } else {
                $email = mb_strtolower(trim((string) $data['email']));
                $alreadyInvited = EventParticipant::query()
                    ->where('event_id', $event->id)
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->exists();

                if ($alreadyInvited) {
                    throw ValidationException::withMessages([
                        'email' => 'This email address is already registered or invited to the event.',
                    ]);
                }

                $data['email'] = $email;
            }

            $inviteeTypeId = $data['invitee_type_id'] ?? null;
            if ($inviteeTypeId) {
                $type = EventInviteeType::query()->where('id', $inviteeTypeId)->where('is_active', true)
                    ->where(function ($query) use ($organization): void { $query->whereNull('organization_id')->orWhere('organization_id', $organization->id); })
                    ->first();
                if (! $type) {
                    throw ValidationException::withMessages(['invitee_type_id' => 'The selected invitee type is not available to this organization.']);
                }
                if (($data['participant_type'] === 'member' && $type->slug !== 'internal-member')
                    || ($data['participant_type'] === 'guest' && $type->slug === 'internal-member')) {
                    throw ValidationException::withMessages(['invitee_type_id' => 'The selected invitee type does not match the participant kind.']);
                }
                if ($type->slug === 'unit-guest') {
                    $validUnit = isset($data['unit_id']) && DB::table('units')->where('organization_id', $organization->id)->where('id', $data['unit_id'])->exists();
                    if (! $validUnit) throw ValidationException::withMessages(['unit_id' => 'Select a unit belonging to this organization for a Unit Guest.']);
                }
            } elseif ($data['participant_type'] === 'member') {
                $inviteeTypeId = EventInviteeType::query()->whereNull('organization_id')->where('slug', 'internal-member')->value('id');
            } else {
                $inviteeTypeId = EventInviteeType::query()->whereNull('organization_id')->where('slug', 'guest')->value('id');
            }

            $participant = EventParticipant::query()->create([
                'organization_id' => $organization->id,
                'event_id' => $event->id,
                'member_id' => $member?->id,
                'participant_type' => $data['participant_type'],
                'invitee_type_id' => $inviteeTypeId,
                'name' => $member ? null : trim((string) $data['name']),
                'email' => $member ? null : $data['email'],
                'phone' => $member ? null : ($data['phone'] ?? null),
                'metadata' => $member ? null : array_filter([
                    'company' => $data['company'] ?? null,
                    'designation' => $data['designation'] ?? null,
                    'group_capacity' => max(1, (int) ($data['capacity'] ?? 1)),
                    'unit_id' => $data['unit_id'] ?? null,
                ], fn ($value) => $value !== null && $value !== ''),
                'status' => 'invited',
                'invited_by' => $inviterId,
                'invited_at' => now(),
            ]);

            // Adding an invitee only creates the participant record. Pass
            // issuance and invitation email delivery are explicit admin actions.
            return $participant->load(['member.user', 'inviter', 'inviteeType', 'pass']);
        });

        return $participant;
    }

    public function registerPublic(Organization $organization, Event $event, array $data): EventParticipant
    {
        $this->assertEventBelongsToOrganization($event, $organization);

        if ($event->status !== EventStatus::Published || $event->visibility !== EventVisibility::Public) {
            throw ValidationException::withMessages([
                'event' => 'Public registration is only available for published public events.',
            ]);
        }

        $email = mb_strtolower(trim((string) $data['email']));
        $customValues = $data['custom_fields'] ?? [];
        $participant = DB::transaction(function () use ($organization, $event, $data, $email, $customValues): EventParticipant {
            $lockedEvent = Event::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($event->id);
            $this->assertRegistrationOpen($lockedEvent);
            $this->assertRegistrationCapacity($lockedEvent);
            $duplicate = EventParticipant::query()->where('event_id', $lockedEvent->id)->whereRaw('LOWER(email) = ?', [$email])->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['email' => 'This email address is already registered for the event.']);
            }

            return EventParticipant::query()->create([
                'organization_id' => $organization->id,
                'event_id' => $event->id,
                'participant_type' => 'guest',
                'invitee_type_id' => EventInviteeType::query()->whereNull('organization_id')->where('slug', 'guest')->value('id'),
                'name' => trim((string) $data['name']),
                'email' => $email,
                'phone' => isset($data['phone']) ? trim((string) $data['phone']) : null,
                'status' => 'registered',
                'registered_at' => now(),
                'metadata' => ['custom_fields' => $customValues],
            ]);
        });

        $this->notifyParticipant($event, $participant, 'registered');

        return $participant;
    }

    public function cancel(Organization $organization, Event $event, EventParticipant $participant): EventParticipant
    {
        $this->assertEventBelongsToOrganization($event, $organization);

        if ((int) $participant->organization_id !== (int) $organization->id
            || (int) $participant->event_id !== (int) $event->id) {
            abort(404);
        }

        $wasCancelled = false;

        $cancelled = DB::transaction(function () use ($organization, $event, $participant, &$wasCancelled): EventParticipant {
            // Keep event -> participant -> pass as the common lock order. This
            // serializes participant cancellation with pass issuance and event cancellation.
            Event::query()
                ->where('organization_id', $organization->id)
                ->lockForUpdate()
                ->findOrFail($event->id);

            $lockedParticipant = EventParticipant::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->findOrFail($participant->id);

            if ($lockedParticipant->status === 'cancelled') {
                return $lockedParticipant->refresh()->load('pass');
            }

            $wasCancelled = true;

            $pass = $lockedParticipant->pass()->lockForUpdate()->first();
            if ($pass && (int) $pass->current_inside > 0) {
                throw ValidationException::withMessages([
                    'participant' => 'A participant cannot be cancelled while people on their pass are inside the event.',
                ]);
            }

            if ($pass && $pass->status === 'active') {
                $pass->status = 'revoked';
                $pass->revoked_at = now();
                $pass->save();
            }

            $lockedParticipant->status = 'cancelled';
            $lockedParticipant->save();

            return $lockedParticipant->refresh()->load('pass');
        });

        if ($wasCancelled) {
            $this->notifyParticipant($event, $cancelled, 'participant_cancelled');
        }

        return $cancelled;
    }

    /** Mark an eligible participant as a no-show after the event has ended. */
    public function markNoShow(Organization $organization, Event $event, EventParticipant $participant): EventParticipant
    {
        $this->assertEventBelongsToOrganization($event, $organization);
        if ((int) $participant->organization_id !== (int) $organization->id
            || (int) $participant->event_id !== (int) $event->id) {
            abort(404);
        }

        return DB::transaction(function () use ($organization, $event, $participant): EventParticipant {
            $lockedEvent = Event::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($event->id);

            // Re-check the cutoff against the locked event row. The event may have
            // been rescheduled after the controller loaded the original model.
            if ($lockedEvent->status !== EventStatus::Completed) {
                throw ValidationException::withMessages([
                    'participant' => 'A participant can only be marked as a no-show after an administrator completes the event.',
                ]);
            }

            $lockedParticipant = EventParticipant::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $lockedEvent->id)
                ->lockForUpdate()
                ->findOrFail($participant->id);

            if (in_array($lockedParticipant->status, ['cancelled', 'declined'], true)) {
                throw ValidationException::withMessages([
                    'participant' => 'Cancelled or declined participants cannot be marked as a no-show.',
                ]);
            }
            if ($lockedParticipant->status === 'no_show') {
                return $lockedParticipant;
            }

            $pass = $lockedParticipant->pass()->lockForUpdate()->first();
            $hasAttendance = $pass && $pass->attendanceScans()->exists();
            if ($hasAttendance || ($pass && (int) $pass->current_inside > 0)) {
                throw ValidationException::withMessages([
                    'participant' => 'A participant with recorded attendance cannot be marked as a no-show.',
                ]);
            }

            $lockedParticipant->status = 'no_show';
            $lockedParticipant->save();

            return $lockedParticipant->refresh()->load('pass');
        });
    }

    public function notifyEventCancellation(Organization $organization, Event $event): void
    {
        $this->assertEventBelongsToOrganization($event, $organization);

        EventParticipant::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id)
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->with('member.user')
            ->chunkById(100, function ($participants) use ($event): void {
                foreach ($participants as $participant) {
                    $this->notifyParticipant($event, $participant, 'event_cancelled');
                }
            });
    }

    private function assertRegistrationOpen(Event $event): void
    {
        $now = now($event->timezone ?: config('app.timezone'));
        if ($event->status !== EventStatus::Published || $event->ends_at?->isPast()) {
            throw ValidationException::withMessages(['event' => 'Registration is closed for this event.']);
        }
        if ($event->registration_opens_at && $now->lt($event->registration_opens_at)) {
            throw ValidationException::withMessages(['event' => 'Registration has not opened yet.']);
        }
        if ($event->registration_closes_at && $now->gt($event->registration_closes_at)) {
            throw ValidationException::withMessages(['event' => 'The registration cutoff has passed.']);
        }
    }

    private function assertRegistrationCapacity(Event $event): void
    {
        if ($event->registration_capacity === null) {
            return;
        }
        $count = EventParticipant::query()
            ->where('organization_id', $event->organization_id)
            ->where('event_id', $event->id)
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->count();
        if ($count >= $event->registration_capacity) {
            throw ValidationException::withMessages(['event' => 'The event registration capacity has been reached.']);
        }
    }

    private function notifyParticipant(Event $event, EventParticipant $participant, string $kind): void
    {
        $participant->loadMissing('member.user');
        $email = $participant->email ?: $participant->member?->user?->email;

        if (! $email) {
            return;
        }

        // EventLifecycleNotification implements ShouldQueue. Apply the policy
        // before queuing so suppressed trial-run mail cannot be delivered later.
        if (! $this->emailDeliveryPolicy->allows($email)) {
            $this->emailDeliveryPolicy->logSuppressed($email, 'event-lifecycle-notification');
            return;
        }

        $name = $participant->name ?: $participant->member?->user?->name ?: 'Participant';

        try {
            Notification::route('mail', $email)->notify(
                new EventLifecycleNotification($event, $kind, $name)
            );
        } catch (\Throwable $exception) {
            // Delivery failure must not roll back a committed registration or cancellation.
            Log::error('Event participant notification delivery failed.', [
                'event_id' => $event->id,
                'participant_id' => $participant->id,
                'kind' => $kind,
                'exception' => $exception::class,
            ]);
        }
    }

    private function assertEventBelongsToOrganization(Event $event, Organization $organization): void
    {
        if ((int) $event->organization_id !== (int) $organization->id) {
            abort(404);
        }
    }
}
