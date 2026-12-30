<?php

use Illuminate\Support\Facades\Route;
use Modules\Events\Http\Middleware\EnsureEventListViewPermission;
use Modules\Events\Http\Middleware\ResolveEventAuthorizationContext;
use Modules\Events\Http\Controllers\Api\EventAttendanceController;
use Modules\Events\Http\Controllers\Api\EventAttendanceCorrectionController;
use Modules\Events\Http\Controllers\Api\EventAttendanceAuditController;
use Modules\Events\Http\Controllers\Api\EventCategoryController;
use Modules\Events\Http\Controllers\Api\EventController;
use Modules\Events\Http\Controllers\Api\EventParticipantController;
use Modules\Events\Http\Controllers\Api\EventReportController;
use Modules\Events\Http\Controllers\Api\EventPassController;
use Modules\Events\Http\Controllers\Api\EventPassAttendeeController;
use Modules\Events\Http\Controllers\Api\EventVolunteerController;
use Modules\Events\Http\Controllers\Api\EventInviteeTypeController;
use Modules\Events\Http\Controllers\Api\EventAudienceController;
use Modules\Events\Http\Controllers\Api\PublicEventRegistrationController;

Route::middleware(['auth:sanctum', 'organization', 'organization.access', 'module:Events', ResolveEventAuthorizationContext::class])
    ->prefix('v1/events')
    ->name('events.')
    ->group(function (): void {
        Route::middleware(EnsureEventListViewPermission::class)->get('/', [EventController::class, 'index'])->name('index');
        Route::middleware(['throttle:events-attendance'])->post('/attendance/scan', [EventAttendanceController::class, 'scan'])->name('attendance.scan');
        Route::middleware('permission:events.attendance.audit.view')->get('/{event}/attendance/corrections', [EventAttendanceCorrectionController::class, 'index'])->whereNumber('event')->name('attendance.corrections.index');
        Route::middleware('permission:events.attendance.correct')->post('/{event}/passes/{pass}/attendance-corrections', [EventAttendanceCorrectionController::class, 'store'])->whereNumber('event')->whereNumber('pass')->name('attendance.corrections.store');
        Route::middleware('permission:events.attendance.audit.view')->get('/{event}/attendance/scans', [EventAttendanceAuditController::class, 'index'])->whereNumber('event')->name('attendance.scans.index');
        Route::middleware('permission:events.view')->get('/invitee-types', [EventInviteeTypeController::class, 'index'])->name('invitee-types.index');
        Route::middleware('permission:events.manage')->post('/invitee-types', [EventInviteeTypeController::class, 'store'])->name('invitee-types.store');
        Route::middleware('permission:events.manage')->put('/invitee-types/{type}', [EventInviteeTypeController::class, 'update'])->whereNumber('type')->name('invitee-types.update');
        Route::middleware('permission:events.manage')->delete('/invitee-types/{type}', [EventInviteeTypeController::class, 'destroy'])->whereNumber('type')->name('invitee-types.destroy');
        Route::middleware('permission:events.invitations.send')->get('/members/search', [EventAudienceController::class, 'members'])->name('members.search');
        Route::middleware('permission:events.view')->get('/audience/options', [EventAudienceController::class, 'options'])->name('audience.options');
        Route::middleware('permission:events.view')->get('/{event}/audience', [EventAudienceController::class, 'show'])->whereNumber('event')->name('audience.show');
        Route::middleware('permission:events.invitations.send')->put('/{event}/audience', [EventAudienceController::class, 'update'])->whereNumber('event')->name('audience.update');
        Route::middleware('permission:events.invitations.send')->post('/{event}/audience/invite', [EventAudienceController::class, 'invite'])->whereNumber('event')->name('audience.invite');
        Route::middleware('permission:events.volunteers.manage')->get('/volunteers/members/search', [EventAudienceController::class, 'members'])->name('volunteers.members.search');
        Route::middleware('permission:events.volunteers.manage')->get('/{event}/volunteers', [EventVolunteerController::class, 'index'])->whereNumber('event')->name('volunteers.index');
        Route::middleware('permission:events.volunteers.manage')->post('/{event}/volunteers', [EventVolunteerController::class, 'store'])->whereNumber('event')->name('volunteers.store');
        Route::middleware('permission:events.volunteers.manage')->delete('/{event}/volunteers/{user}', [EventVolunteerController::class, 'destroy'])->whereNumber('event')->whereNumber('user')->name('volunteers.destroy');
        Route::middleware('permission:events.manage')->post('/', [EventController::class, 'store'])->name('store');

        Route::middleware('permission:events.view')->get('/categories', [EventCategoryController::class, 'index'])->name('categories.index');
        Route::middleware('permission:events.manage')->post('/categories', [EventCategoryController::class, 'store'])->name('categories.store');
        Route::middleware('permission:events.view')->get('/categories/{category}', [EventCategoryController::class, 'show'])->whereNumber('category')->name('categories.show');
        Route::middleware('permission:events.manage')->put('/categories/{category}', [EventCategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
        Route::middleware('permission:events.manage')->delete('/categories/{category}', [EventCategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

        Route::get('/reports/summary', [EventReportController::class, 'organizationSummary'])->name('reports.summary');
        Route::get('/reports/summary/export', [EventReportController::class, 'exportOrganizationSummary'])->name('reports.summary.export');
        Route::get('/reports/categories', [EventReportController::class, 'categories'])->name('reports.categories');
        Route::get('/reports/categories/export', [EventReportController::class, 'exportCategories'])->name('reports.categories.export');

        Route::middleware('permission:events.view')->get('/{event}', [EventController::class, 'show'])->whereNumber('event')->name('show');
        Route::middleware('permission:events.manage')->put('/{event}', [EventController::class, 'update'])->whereNumber('event')->name('update');
        Route::middleware('permission:events.publish')->post('/{event}/publish', [EventController::class, 'publish'])->whereNumber('event')->name('publish');
        Route::middleware('permission:events.publish')->post('/{event}/complete', [EventController::class, 'complete'])->whereNumber('event')->name('complete');
        Route::middleware('permission:events.publish')->post('/{event}/cancel', [EventController::class, 'cancel'])->whereNumber('event')->name('cancel');
        Route::middleware('permission:events.view')->get('/{event}/participants', [EventParticipantController::class, 'index'])->whereNumber('event')->name('participants.index');
        Route::get('/{event}/report', [EventReportController::class, 'summary'])->whereNumber('event')->name('report.summary');
        Route::get('/{event}/reports/registrations', [EventReportController::class, 'registrations'])->whereNumber('event')->name('reports.registrations');
        Route::get('/{event}/reports/registrations/export', [EventReportController::class, 'exportRegistrations'])->whereNumber('event')->name('reports.registrations.export');
        Route::get('/{event}/reports/attendance', [EventReportController::class, 'attendance'])->whereNumber('event')->name('reports.attendance');
        Route::get('/{event}/reports/attendance/export', [EventReportController::class, 'exportAttendance'])->whereNumber('event')->name('reports.attendance.export');
        Route::get('/{event}/reports/passes', [EventReportController::class, 'passes'])->whereNumber('event')->name('reports.passes');
        Route::get('/{event}/reports/passes/export', [EventReportController::class, 'exportPasses'])->whereNumber('event')->name('reports.passes.export');
        Route::middleware('permission:events.invitations.send')->post('/{event}/participants', [EventParticipantController::class, 'store'])->whereNumber('event')->name('participants.store');
        Route::middleware('permission:events.invitations.send')->post('/{event}/participants/send-invitations', [EventParticipantController::class, 'sendBulkInvitations'])->whereNumber('event')->name('participants.send-bulk-invitations');
        Route::middleware('permission:events.invitations.send')->post('/{event}/participants/{participant}/send-invitation', [EventParticipantController::class, 'sendInvitation'])->whereNumber('event')->whereNumber('participant')->name('participants.send-invitation');
        Route::middleware('permission:events.invitations.send')->post('/{event}/participants/{participant}/pass', [EventPassController::class, 'issue'])->whereNumber('event')->whereNumber('participant')->name('participants.pass.issue');
        Route::middleware('permission:events.invitations.send')->get('/{event}/passes/{pass}/print', [EventPassController::class, 'print'])->whereNumber('event')->whereNumber('pass')->name('passes.print');
        Route::middleware('permission:events.invitations.send')->get('/{event}/pass-deliveries', [EventPassController::class, 'deliveryStatus'])->whereNumber('event')->name('passes.delivery-status');
        Route::middleware(['permission:events.invitations.send', 'throttle:events-pass-retry'])->post('/{event}/passes/{pass}/retry-delivery', [EventPassController::class, 'retryDelivery'])->whereNumber('event')->whereNumber('pass')->name('passes.retry-delivery');
        Route::middleware('permission:events.participants.no_show')->post('/{event}/participants/{participant}/no-show', [EventParticipantController::class, 'noShow'])->whereNumber('event')->whereNumber('participant')->name('participants.no-show');
        Route::middleware('permission:events.invitations.send')->post('/{event}/participants/{participant}/cancel', [EventParticipantController::class, 'cancel'])->whereNumber('event')->whereNumber('participant')->name('participants.cancel');
        Route::middleware('permission:events.invitations.send')->post('/{event}/passes/{pass}/revoke', [EventPassController::class, 'revoke'])->whereNumber('event')->whereNumber('pass')->name('passes.revoke');
        Route::middleware('permission:events.invitations.send')->get('/{event}/passes/{pass}/attendees', [EventPassAttendeeController::class, 'index'])->whereNumber('event')->whereNumber('pass')->name('passes.attendees.index');
        Route::middleware('permission:events.invitations.send')->post('/{event}/passes/{pass}/attendees', [EventPassAttendeeController::class, 'store'])->whereNumber('event')->whereNumber('pass')->name('passes.attendees.store');
        Route::middleware('permission:events.invitations.send')->put('/{event}/passes/{pass}/attendees/{attendee}', [EventPassAttendeeController::class, 'update'])->whereNumber('event')->whereNumber('pass')->whereNumber('attendee')->name('passes.attendees.update');
        Route::middleware('permission:events.invitations.send')->delete('/{event}/passes/{pass}/attendees/{attendee}', [EventPassAttendeeController::class, 'destroy'])->whereNumber('event')->whereNumber('pass')->whereNumber('attendee')->name('passes.attendees.destroy');
    });


// Public registration intentionally omits authentication and organization.access.
// Organization context is still resolved from the organization host, and the
// Events module must be enabled for that organization.
Route::middleware(['organization', 'module:Events'])
    ->prefix('v1/public/events')
    ->name('events.public.')
    ->group(function (): void {
        Route::post('/{event}/registrations', [PublicEventRegistrationController::class, 'store'])
            ->whereNumber('event')
            ->middleware('throttle:events-public-registration')
            ->name('registrations.store');
    });

// Pass-token lookup is intended for the check-in workflow. It returns only minimum display details.
Route::middleware(['organization', 'module:Events'])
    ->prefix('v1/public/event-passes')
    ->name('events.public.passes.')
    ->group(function (): void {
        Route::post('/validate', [EventPassController::class, 'validateToken'])
            ->middleware('throttle:events-public-pass-validation')
            ->name('validate');
    });
