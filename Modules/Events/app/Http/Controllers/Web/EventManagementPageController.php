<?php

namespace Modules\Events\Http\Controllers\Web;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Unit;
use Modules\Core\Services\AuthorizationService;
use Modules\Events\Data\EventAuthorizationContext;
use Modules\Events\Models\EventCategory;
use Modules\Events\Models\EventVolunteer;
use Modules\Events\Services\EventManagementService;

class EventManagementPageController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        EventManagementService $events,
    ) {
        return $this->renderPage($request, $currentOrganization, $authorization, $events);
    }

    public function show(
        Request $request,
        int $event,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        EventManagementService $events,
    ) {
        return $this->renderPage($request, $currentOrganization, $authorization, $events, $event);
    }

    private function renderPage(
        Request $request,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        EventManagementService $events,
        ?int $selectedEventId = null,
    ) {
        $organization = $currentOrganization->get();
        abort_unless($organization instanceof Organization, 404, 'Organization not found.');

        $volunteerEventIds = $request->attributes->get('events.view.volunteer_event_ids', []);
        $visibleQuery = $volunteerEventIds !== []
            ? \Modules\Events\Models\Event::query()->where('organization_id', $organization->id)->whereIn('id', $volunteerEventIds)
            : $events->queryVisibleTo($organization, $request->user(), 'events.view');
        $visibleQuery->with(['category:id,name', 'unit:id,name']);

        $selectedEvent = null;
        $activeTab = in_array($request->query('tab'), ['upcoming', 'completed', 'cancelled'], true)
            ? $request->query('tab')
            : 'upcoming';

        if ($selectedEventId !== null) {
            $selectedEvent = (clone $visibleQuery)->whereKey($selectedEventId)->firstOrFail();
            $visibleEvents = collect([$selectedEvent]);
        } else {
            $listQuery = clone $visibleQuery;

            if ($activeTab === 'upcoming') {
                $listQuery->whereNotIn('status', ['cancelled', 'completed']);
            } elseif ($activeTab === 'completed') {
                $listQuery->where('status', 'completed');
            } else {
                $listQuery->where('status', 'cancelled');
            }

            $listQuery = $activeTab === 'upcoming'
                ? $listQuery->orderBy('starts_at')
                : $listQuery->orderByDesc('starts_at');

            $visibleEvents = $listQuery
                ->paginate(15)
                ->withQueryString();
        }

        $units = Unit::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $canManageOrganization = $authorization->can(
            $request->user(),
            'events.manage',
            new AuthorizationContext((int) $organization->id),
        );

        $manageableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.manage',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $canPublishOrganization = $authorization->can(
            $request->user(),
            'events.publish',
            new AuthorizationContext((int) $organization->id),
        );

        $publishableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.publish',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $canInviteOrganization = $authorization->can(
            $request->user(),
            'events.invitations.send',
            new AuthorizationContext((int) $organization->id),
        );
        $inviteableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.invitations.send',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $canManageVolunteersOrganization = $authorization->can(
            $request->user(),
            'events.volunteers.manage',
            new AuthorizationContext((int) $organization->id),
        );
        $volunteerableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.volunteers.manage',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        // Event-specific active volunteer assignment is the scan authorization.
        // The attendance service rechecks this against the scanned pass's event.
        $canScanEvents = EventVolunteer::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', (int) $request->user()->getAuthIdentifier())
            ->where('status', 'active')
            ->whereHas('event', fn ($query) => $query->where('status', 'published'))
            ->exists();

        $reportableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.reports.view',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $canAuditAttendanceOrganization = $authorization->can(
            $request->user(),
            'events.attendance.audit.view',
            new AuthorizationContext((int) $organization->id),
        );
        $auditableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.attendance.audit.view',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $canCorrectAttendanceOrganization = $authorization->can(
            $request->user(),
            'events.attendance.correct',
            new AuthorizationContext((int) $organization->id),
        );
        $correctableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.attendance.correct',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $canManageNoShowsOrganization = $authorization->can(
            $request->user(),
            'events.participants.no_show',
            new AuthorizationContext((int) $organization->id),
        );
        $noShowManageableUnitIds = $units->filter(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.participants.no_show',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ))->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();

        $categories = EventCategory::query()
            ->where('organization_id', $organization->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('events::index', [
            'events' => $visibleEvents,
            'detailMode' => $selectedEvent !== null,
            'selectedEvent' => $selectedEvent,
            'activeTab' => $activeTab,
            'organization' => $organization,
            'units' => $units,
            'categories' => $categories,
            'canManageOrganization' => $canManageOrganization,
            'canCreateEvents' => $canManageOrganization || $manageableUnitIds !== [],
            'manageableUnitIds' => $manageableUnitIds,
            'canPublishOrganization' => $canPublishOrganization,
            'publishableUnitIds' => $publishableUnitIds,
            'canInviteOrganization' => $canInviteOrganization,
            'canManageVolunteersOrganization' => $canManageVolunteersOrganization,
            'volunteerableUnitIds' => $volunteerableUnitIds,
            'inviteableUnitIds' => $inviteableUnitIds,
            'canScanEvents' => $canScanEvents,
            'canViewReports' => $authorization->can($request->user(), 'events.reports.view', new AuthorizationContext((int) $organization->id)),
            'reportableUnitIds' => $reportableUnitIds,
            'canAuditAttendanceOrganization' => $canAuditAttendanceOrganization,
            'auditableUnitIds' => $auditableUnitIds,
            'canCorrectAttendanceOrganization' => $canCorrectAttendanceOrganization,
            'correctableUnitIds' => $correctableUnitIds,
            'canManageNoShowsOrganization' => $canManageNoShowsOrganization,
            'noShowManageableUnitIds' => $noShowManageableUnitIds,
        ]);
    }
}
