<?php

namespace Modules\Events\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Modules\Core\Models\Organization;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventAttendanceScan;

class EventAttendanceAuditService
{
    /**
     * Return a filtered, paginated attendance audit trail for one event.
     * All filters are applied inside the organization and event scope.
     */
    public function paginate(
        Organization $organization,
        Event $event,
        array $filters,
        int $perPage = 25,
    ): LengthAwarePaginator {
        $query = EventAttendanceScan::query()
            ->where('organization_id', $organization->id)
            ->where('event_id', $event->id)
            ->with([
                'scanner:id,name,email',
                'pass:id,event_id,event_participant_id,capacity,status',
                'pass.participant:id,name,participant_type,email,member_id',
                'pass.participant.member.unit:id,name',
                'attendee:id,name,category,status',
            ]);

        if (isset($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (isset($filters['pass_id'])) {
            $query->where('event_pass_id', $filters['pass_id']);
        }

        if (isset($filters['attendee_id'])) {
            $query->where('event_pass_attendee_id', $filters['attendee_id']);
        }

        if (isset($filters['scanned_by'])) {
            $query->where('scanned_by', $filters['scanned_by']);
        }

        if (isset($filters['from'])) {
            $from = Carbon::parse($filters['from']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['from'])) {
                $from = $from->startOfDay();
            }
            $query->where('scanned_at', '>=', $from);
        }

        if (isset($filters['to'])) {
            $to = Carbon::parse($filters['to']);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['to'])) {
                $to = $to->endOfDay();
            }
            $query->where('scanned_at', '<=', $to);
        }

        return $query
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
