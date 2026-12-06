<?php

namespace Modules\Events\Http\Controllers\Web;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Unit;
use Modules\Core\Services\AuthorizationService;
use Modules\Events\Models\EventCategory;
use Modules\Events\Services\EventManagementService;

class EventManagementPageController extends Controller
{
    public function __invoke(
        Request $request,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        EventManagementService $events,
    ) {
        $organization = $currentOrganization->get();
        abort_unless($organization instanceof Organization, 404, 'Organization not found.');

        $visibleEvents = $events->queryVisibleTo($organization, $request->user(), 'events.view')
            ->with(['category:id,name', 'unit:id,name'])
            ->orderByDesc('starts_at')
            ->limit(100)
            ->get();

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

        $canScanOrganization = $authorization->can(
            $request->user(),
            'events.attendance.scan',
            new AuthorizationContext((int) $organization->id),
        );
        $canScanAnyUnit = $units->contains(fn (Unit $unit): bool => $authorization->can(
            $request->user(),
            'events.attendance.scan',
            new AuthorizationContext((int) $organization->id, (int) $unit->id),
        ));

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
            'canScanEvents' => $canScanOrganization || $canScanAnyUnit,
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
