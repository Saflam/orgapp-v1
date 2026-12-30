<?php

namespace Modules\Events\Http\Controllers\Web;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Organization;
use Modules\Events\Enums\EventStatus;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventPass;

class PublicEventPassController extends Controller
{
    public function show(int $organization, int $event, int $pass)
    {
        $organizationRecord = Organization::query()->findOrFail($organization);
        $eventRecord = Event::query()
            ->where('organization_id', $organizationRecord->id)
            ->findOrFail($event);
        $passRecord = EventPass::query()
            ->where('organization_id', $organizationRecord->id)
            ->where('event_id', $eventRecord->id)
            ->with(['participant.member.user', 'participant.inviteeType'])
            ->findOrFail($pass);

        if ($passRecord->status !== 'active'
            || $eventRecord->status !== EventStatus::Published
            || ($eventRecord->ends_at !== null && $eventRecord->ends_at->lessThanOrEqualTo(now()))) {
            abort(404);
        }

        $qrSvg = null;
        if ($passRecord->qr_artifact_path && Storage::disk('local')->exists($passRecord->qr_artifact_path)) {
            try {
                $qrSvg = Crypt::decryptString(Storage::disk('local')->get($passRecord->qr_artifact_path));
            } catch (\Throwable) {
                abort(404);
            }
        }

        $participant = $passRecord->participant;
        $participantName = $participant->member?->user?->name ?: $participant->name ?: 'Event participant';

        return response()->view('events::pass-print', [
            'organization' => $organizationRecord,
            'event' => $eventRecord,
            'pass' => $passRecord,
            'participant' => $participant,
            'participantName' => $participantName,
            'qrSvg' => $qrSvg,
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
