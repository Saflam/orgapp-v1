<?php

namespace Modules\Events\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Enums\EventStatus;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventParticipant;
use Modules\Events\Models\EventPass;
use Modules\Events\Jobs\DeliverEventPassEmail;
use Modules\Member\Models\Member;
use Illuminate\Support\Str;

class EventPassService
{
    /**
     * Issue one bearer pass per participant. Only the hash is persisted; the raw token is
     * returned once to the authorized issuer. An encrypted QR artifact is retained in
     * private storage for authorized administrator viewing/printing and pass email delivery;
     * neither the token nor recipient address is stored in the job payload.
     */
    public function issue(Organization $organization, Event $event, EventParticipant $participant, ?int $issuerId): array
    {
        if ((int) $event->organization_id !== (int) $organization->id
            || (int) $participant->organization_id !== (int) $organization->id
            || (int) $participant->event_id !== (int) $event->id) {
            abort(404);
        }

        $token = Str::random(64);
        $qrPath = 'events/pass-qr/'.Str::uuid().'.enc';

        // Keep a private encrypted QR artifact so authorized administrators can
        // view and print the same pass later. The bearer token itself is never stored.
        $qrSvg = QrCodeSvgGenerator::generate($token);
        if (! Storage::disk('local')->put($qrPath, Crypt::encryptString($qrSvg))) {
            throw new \RuntimeException('Unable to store the encrypted event pass QR artifact.');
        }

        try {
            [$pass, $lockedParticipant] = DB::transaction(function () use ($organization, $event, $participant, $issuerId, $token, $qrPath): array {
                $lockedEvent = Event::query()
                    ->where('organization_id', $organization->id)
                    ->lockForUpdate()
                    ->findOrFail($event->id);

                $lockedParticipant = EventParticipant::query()
                    ->where('organization_id', $organization->id)
                    ->where('event_id', $lockedEvent->id)
                    ->lockForUpdate()
                    ->findOrFail($participant->id);

                if ($lockedEvent->status !== EventStatus::Published) {
                    throw ValidationException::withMessages(['event' => 'Passes can only be issued for published events.']);
                }

                if ($lockedEvent->ends_at !== null && $lockedEvent->ends_at->lessThanOrEqualTo(now())) {
                    throw ValidationException::withMessages(['event' => 'Passes cannot be issued after the event has ended.']);
                }

                if (in_array($lockedParticipant->status, ['cancelled', 'declined'], true)) {
                    throw ValidationException::withMessages(['participant' => 'A cancelled or declined participant cannot receive a pass.']);
                }

                if (EventPass::query()->where('event_participant_id', $lockedParticipant->id)->exists()) {
                    throw ValidationException::withMessages(['participant' => 'A pass has already been issued to this participant.']);
                }

                $pass = EventPass::query()->create([
                    'organization_id' => $organization->id,
                    'event_id' => $lockedEvent->id,
                    'event_participant_id' => $lockedParticipant->id,
                    'token_hash' => hash('sha256', $token),
                    'qr_artifact_path' => $qrPath,
                    'status' => 'active',
                    'capacity' => max(1, (int) ($lockedParticipant->metadata['group_capacity'] ?? 1)),
                    'issued_at' => now(),
                    'issued_by' => $issuerId,
                    'notification_delivery_status' => 'not_requested',
                ]);

                return [$pass, $lockedParticipant];
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($qrPath);
            throw $exception;
        }

        $email = $lockedParticipant->email;
        if (! $email && $lockedParticipant->member_id) {
            $member = Member::query()->with('user')->find($lockedParticipant->member_id);
            $email = $member?->user?->email;
        }

        if ($email) {
            try {
                $pass->forceFill(['notification_delivery_status' => 'queued'])->save();
                DeliverEventPassEmail::dispatch($pass->id, $qrPath)->afterCommit();
            } catch (\Throwable $exception) {
                $pass->forceFill([
                    'notification_delivery_status' => 'failed',
                    'notification_failed_at' => now(),
                ])->save();
                Log::error('Unable to queue event pass email.', [
                    'event_pass_id' => $pass->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        $pass->refresh();

        return [
            'pass' => $pass,
            'token' => $token,
            'qr_payload' => $token,
            'notification_queued_to' => $email,
            'notification_status' => $pass->notification_delivery_status,
        ];
    }

    /**
     * Explicitly send (or resend) an invitation email for one participant.
     * A pass is created only when the administrator requests email delivery.
     */
    public function sendInvitationEmail(Organization $organization, Event $event, EventParticipant $participant, ?int $issuerId): EventPass
    {
        if ((int) $event->organization_id !== (int) $organization->id
            || (int) $participant->organization_id !== (int) $organization->id
            || (int) $participant->event_id !== (int) $event->id) {
            abort(404);
        }

        if (in_array($participant->status, ['cancelled', 'declined'], true)) {
            throw ValidationException::withMessages(['participant' => 'Cancelled or declined invitees cannot receive invitation emails.']);
        }

        $participant->loadMissing(['member.user', 'pass']);
        $recipient = $participant->email ?: $participant->member?->user?->email;
        if (! $recipient) {
            throw ValidationException::withMessages(['email' => 'This invitee does not have a deliverable email address.']);
        }

        if (! $participant->pass) {
            $issued = $this->issue($organization, $event, $participant, $issuerId);
            if ($issued['pass']->notification_delivery_status === 'failed') {
                throw ValidationException::withMessages(['notification' => 'The invitation email could not be queued. Please try again.']);
            }
            return $issued['pass'];
        }

        $pass = $participant->pass;
        if (in_array($pass->notification_delivery_status, ['queued', 'sending'], true)) {
            throw ValidationException::withMessages(['notification' => 'An invitation email is already queued or being sent to this invitee.']);
        }

        return $this->retryDelivery($organization, $event, $pass);
    }

    public function revoke(Organization $organization, Event $event, EventPass $pass): EventPass
    {
        if ((int) $event->organization_id !== (int) $organization->id
            || (int) $pass->organization_id !== (int) $organization->id
            || (int) $pass->event_id !== (int) $event->id) {
            abort(404);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($organization, $event, $pass): EventPass {
            $lockedPass = EventPass::query()
                ->where('organization_id', $organization->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->findOrFail($pass->id);

            if ($lockedPass->status === 'revoked') {
                return $lockedPass;
            }

            if ((int) $lockedPass->current_inside > 0) {
                throw ValidationException::withMessages([
                    'pass' => 'A pass cannot be revoked while people are recorded inside the event.',
                ]);
            }

            $lockedPass->status = 'revoked';
            $lockedPass->revoked_at = now();
            $lockedPass->save();

            return $lockedPass->refresh();
        });
    }



    /**
     * Safely resend a pass email by rotating the bearer token. The old QR token
     * becomes invalid immediately; the replacement is only delivered by email.
     */
    public function retryDelivery(Organization $organization, Event $event, EventPass $pass): EventPass
    {
        if ((int) $event->organization_id !== (int) $organization->id
            || (int) $pass->organization_id !== (int) $organization->id
            || (int) $pass->event_id !== (int) $event->id) {
            abort(404);
        }

        $newToken = Str::random(64);
        $newQrPath = 'events/pass-qr/'.Str::uuid().'.enc';
        $qrSvg = QrCodeSvgGenerator::generate($newToken);
        if (! Storage::disk('local')->put($newQrPath, Crypt::encryptString($qrSvg))) {
            throw new \RuntimeException('Unable to store the encrypted replacement event pass QR artifact.');
        }
        $oldQrPath = $pass->qr_artifact_path;

        // Lock event before pass and participant so cancellation, expiry, retry,
        // and attendance operations serialize against the same event lifecycle.
        try {
            $lockedPass = DB::transaction(function () use ($organization, $event, $pass, $newToken, $newQrPath): EventPass {
                $lockedEvent = Event::query()
                    ->where('organization_id', $organization->id)
                    ->lockForUpdate()
                    ->findOrFail($event->id);
    
                // Match participant cancellation's event -> participant -> pass
                // lock order to avoid a participant/pass deadlock.
                $participant = EventParticipant::query()
                    ->where('organization_id', $organization->id)
                    ->where('event_id', $lockedEvent->id)
                    ->lockForUpdate()
                    ->findOrFail($pass->event_participant_id);
    
                $lockedPass = EventPass::query()
                    ->where('organization_id', $organization->id)
                    ->where('event_id', $lockedEvent->id)
                    ->lockForUpdate()
                    ->findOrFail($pass->id);
    
                if ($lockedEvent->status !== EventStatus::Published) {
                    throw ValidationException::withMessages(['event' => 'Invitation emails can only be sent for published events.']);
                }
    
                if ($lockedEvent->ends_at !== null && $lockedEvent->ends_at->lessThanOrEqualTo(now())) {
                    throw ValidationException::withMessages(['event' => 'Invitation emails cannot be sent after the event has ended.']);
                }
    
                if ($lockedPass->status !== 'active') {
                    throw ValidationException::withMessages(['pass' => 'Only active passes can receive an invitation email.']);
                }
                if ((int) $lockedPass->current_inside > 0) {
                    throw ValidationException::withMessages(['pass' => 'Pass delivery cannot be resent while people are recorded inside the event.']);
                }
                if (! in_array($lockedPass->notification_delivery_status, ['failed', 'sent', 'not_requested'], true)) {
                    throw ValidationException::withMessages(['notification' => 'This pass is not currently available for a new email delivery.']);
                }
                if (in_array($participant->status, ['cancelled', 'declined'], true)) {
                    throw ValidationException::withMessages(['participant' => 'A cancelled or declined participant cannot receive a pass.']);
                }
    
                $recipient = $participant->email;
                if (! $recipient && $participant->member_id) {
                    $member = Member::query()->with('user')->find($participant->member_id);
                    $recipient = $member?->user?->email;
                }
                if (! $recipient) {
                    throw ValidationException::withMessages(['notification' => 'The participant has no deliverable email address.']);
                }
    
                // Rotate the hash in the same transaction as the state checks. A
                // concurrent retry will observe "queued" and cannot rotate again.
                $lockedPass->token_hash = hash('sha256', $newToken);
                $lockedPass->qr_artifact_path = $newQrPath;
                $lockedPass->notification_delivery_status = 'queued';
                $lockedPass->notification_sent_at = null;
                $lockedPass->notification_failed_at = null;
                $lockedPass->save();
                return $lockedPass;
        });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($newQrPath);
            throw $exception;
        }

        if ($oldQrPath && $oldQrPath !== $newQrPath) {
            Storage::disk('local')->delete($oldQrPath);
        }

        try {
            DeliverEventPassEmail::dispatch($lockedPass->id, $newQrPath)->afterCommit();
        } catch (\Throwable $exception) {
            $lockedPass->forceFill([
                'notification_delivery_status' => 'failed',
                'notification_failed_at' => now(),
            ])->save();
            Log::error('Unable to retry event pass email.', [
                'event_pass_id' => $lockedPass->id,
                'exception' => $exception::class,
            ]);
            throw ValidationException::withMessages(['notification' => 'The pass email could not be queued. Please retry later.']);
        }

        return $lockedPass->refresh();
    }

    /** Return organization-scoped delivery counts and a paginated failure list. */
    public function deliveryStatus(Organization $organization, Event $event): array
    {
        if ((int) $event->organization_id !== (int) $organization->id) {
            abort(404);
        }

        $base = EventPass::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id);

        $counts = (clone $base)
            ->selectRaw('notification_delivery_status, COUNT(*) as aggregate')
            ->groupBy('notification_delivery_status')
            ->pluck('aggregate', 'notification_delivery_status');

        $failed = (clone $base)
            ->where('notification_delivery_status', 'failed')
            ->with(['participant:id,name,email,event_id,member_id', 'participant.member.user', 'event:id,status,ends_at'])
            ->orderByDesc('notification_failed_at')
            ->paginate(20);

        $failed->getCollection()->transform(function (EventPass $pass): array {
            $participant = $pass->participant;
            $recipientAvailable = filled($participant?->email) || filled($participant?->member?->user?->email);
            $eventCanRetry = $pass->event?->status === EventStatus::Published
                && ($pass->event->ends_at === null || $pass->event->ends_at->isFuture());

            return [
                'pass_id' => $pass->id,
                'participant_id' => $pass->event_participant_id,
                'participant_name' => $pass->participant?->name
                    ?: $pass->participant?->member?->user?->name,
                'status' => $pass->notification_delivery_status,
                'failed_at' => $pass->notification_failed_at,
                'retryable' => $pass->status === 'active'
                    && (int) $pass->current_inside === 0
                    && ! in_array($participant?->status, ['cancelled', 'declined'], true)
                    && $recipientAvailable
                    && $eventCanRetry,
            ];
        });

        return [
            'counts' => [
                'not_requested' => (int) ($counts['not_requested'] ?? 0),
                'queued' => (int) ($counts['queued'] ?? 0),
                'sending' => (int) ($counts['sending'] ?? 0),
                'sent' => (int) ($counts['sent'] ?? 0),
                'failed' => (int) ($counts['failed'] ?? 0),
                'cancelled' => (int) ($counts['cancelled'] ?? 0),
            ],
            'failed' => $failed,
        ];
    }

    public function findByToken(Organization $organization, string $token): ?EventPass
    {
        if (strlen($token) < 40 || strlen($token) > 128) {
            return null;
        }

        // Pass validation must be tenant-scoped even when the bearer token is valid.
        $pass = EventPass::query()
            ->where('organization_id', $organization->id)
            ->where('token_hash', hash('sha256', $token))
            ->with(['event', 'participant'])
            ->first();

        if (! $pass) {
            return null;
        }

        if ($pass->status === 'active'
            && $pass->event?->ends_at !== null
            && $pass->event->ends_at->lessThanOrEqualTo(now())) {
            app(EventPassExpiryService::class)->expireEvent((int) $pass->event_id);
            return null;
        }

        return $pass->status === 'active' ? $pass : null;
    }
}
