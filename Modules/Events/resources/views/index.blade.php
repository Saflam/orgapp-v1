@component('core::layouts.organization-admin', ['layoutOrganization' => $organization, 'pageTitle' => 'Events'])
    <input type="hidden" id="events-csrf-token" value="{{ csrf_token() }}">
    <main class="events-page mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wide text-indigo-600">Organization</p>
                <h1 class="mt-1 text-3xl font-bold text-gray-900">Events</h1>
                <p class="mt-2 text-sm text-gray-600">Create events, manage registrations, issue passes and review attendance.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if($canCreateEvents)<button type="button" id="open-create" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Create event</button>@endif
                @if($canManageOrganization)<button type="button" id="open-categories" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Manage categories</button>@endif
                @if($canScanEvents)<button type="button" id="open-scan" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Scan pass</button>@endif
            </div>
        </div>

        <div id="feedback" class="hidden rounded-lg border px-4 py-3 text-sm" role="status" aria-live="polite"></div>

        @if($detailMode && $selectedEvent)
            @php
                $eventTimezone = $selectedEvent->timezone ?: ($organization->timezone ?: config('app.timezone'));
                $eventScheduleStatus = $selectedEvent->schedule_status;
                $eventStatusLabel = match ($eventScheduleStatus) {
                    'ongoing' => 'Ongoing',
                    'upcoming' => 'Upcoming',
                    'completed' => 'Completed',
                    'cancelled' => 'Cancelled',
                    default => 'Draft',
                };
                $eventStatusClasses = match ($eventScheduleStatus) {
                    'ongoing' => 'bg-emerald-100 text-emerald-800',
                    'upcoming' => 'bg-blue-100 text-blue-800',
                    'completed' => 'bg-slate-100 text-slate-700',
                    'cancelled' => 'bg-rose-100 text-rose-800',
                    default => 'bg-amber-100 text-amber-800',
                };
                $eventCoverUrl = $selectedEvent->cover_image_path
                    ? \Illuminate\Support\Facades\Storage::url($selectedEvent->cover_image_path)
                    : null;
                $eventThumbnailUrl = $selectedEvent->thumbnail_image_path
                    ? \Illuminate\Support\Facades\Storage::url($selectedEvent->thumbnail_image_path)
                    : null;
            @endphp
            <section class="event-workspace-header overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm" aria-label="Event workspace header">
                <div class="event-hero relative flex min-h-[220px] items-end bg-slate-800">
                    @if($eventCoverUrl)
                        <img src="{{ $eventCoverUrl }}" alt="Cover image for {{ $selectedEvent->title }}" class="absolute inset-0 h-full w-full object-cover">
                    @else
                        <div class="absolute inset-0 bg-gradient-to-br from-sky-800 via-blue-800 to-slate-900"></div>
                        <div class="event-hero-pattern absolute inset-0" aria-hidden="true"></div>
                    @endif
                    <div class="absolute inset-0 bg-gradient-to-r from-slate-950/85 via-slate-950/55 to-slate-950/15"></div>
                    <div class="relative z-10 flex w-full flex-wrap items-end gap-4 p-5 sm:p-7">
                        <div class="event-thumbnail-shell h-20 w-20 shrink-0 overflow-hidden rounded-xl border-2 border-white/80 bg-white/15 shadow-lg sm:h-24 sm:w-24">
                            @if($eventThumbnailUrl)
                                <img src="{{ $eventThumbnailUrl }}" alt="{{ $selectedEvent->title }} thumbnail" class="h-full w-full object-cover">
                            @elseif($eventCoverUrl)
                                <img src="{{ $eventCoverUrl }}" alt="{{ $selectedEvent->title }} thumbnail" class="h-full w-full object-cover">
                            @else
                                <div class="flex h-full w-full items-center justify-center bg-white/15 text-white" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" class="h-9 w-9" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3.5" y="4.5" width="17" height="16" rx="2"></rect><path d="M7.5 2.5v4M16.5 2.5v4M3.5 9h17M8 13h3m-3 3h8"></path></svg>
                                </div>
                            @endif
                        </div>
                        <div class="min-w-0 flex-1 text-white">
                            <div class="mb-2 flex flex-wrap items-center gap-2">
                                <a href="{{ route('events.management') }}" class="text-sm font-medium text-white/85 transition hover:text-white">&larr; Back to events</a>
                                <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $eventStatusClasses }}">{{ $eventStatusLabel }}</span>
                            </div>
                            <h2 class="break-words text-2xl font-bold tracking-tight sm:text-3xl">{{ $selectedEvent->title }}</h2>
                            <div class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-white/90">
                                @if($selectedEvent->starts_at)
                                    <span class="inline-flex items-center gap-2">
                                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M16 3v4M8 3v4M3 10h18"></path></svg>
                                        {{ $selectedEvent->starts_at->timezone($eventTimezone)->format('D, d M Y') }}
                                        <span>{{ $selectedEvent->starts_at->timezone($eventTimezone)->format('g:i A') }}@if($selectedEvent->ends_at) – {{ $selectedEvent->ends_at->timezone($eventTimezone)->format('g:i A') }}@endif</span>
                                    </span>
                                @endif
                                @if($selectedEvent->venue_name || $selectedEvent->venue_address)
                                    <span class="inline-flex items-center gap-2">
                                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"></path><circle cx="12" cy="10" r="2.5"></circle></svg>
                                        {{ $selectedEvent->venue_name ?: $selectedEvent->venue_address }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
                <nav class="event-workspace-nav" aria-label="Event management sections">
                    <div class="event-workspace-nav-inner">
                        <button type="button" class="workspace-tab is-active" data-workspace-tab="overview" aria-current="page">Overview</button>
                        <button type="button" class="workspace-tab" data-workspace-tab="details">Details</button>
                        <button type="button" class="workspace-tab" data-workspace-tab="invitees">Invitees</button>
                        <button type="button" class="workspace-tab" data-workspace-tab="volunteers">Volunteers</button>
                        <button type="button" class="workspace-tab" data-workspace-tab="attendance">Attendance</button>
                        <button type="button" class="workspace-tab" data-workspace-tab="reports">Reports</button>
                    </div>
                </nav>
            </section>
        @endif

        <section id="event-list-section" class="rounded-xl border border-gray-200 bg-white shadow-sm {{ $detailMode ? 'hidden' : '' }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4">
                <h2 class="font-semibold text-gray-900">Event list</h2>
                <input id="event-search" type="search" placeholder="Search events on this page" class="w-full rounded-lg border-gray-300 text-sm sm:w-72">
            </div>
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-5 py-3">
                <a href="{{ route('events.management', ['tab' => 'upcoming']) }}" class="rounded-md px-3 py-2 text-sm font-medium {{ $activeTab === 'upcoming' ? 'bg-indigo-600 text-white' : 'border border-gray-300 text-gray-700' }}">Upcoming</a>
                <a href="{{ route('events.management', ['tab' => 'completed']) }}" class="rounded-md px-3 py-2 text-sm font-medium {{ $activeTab === 'completed' ? 'bg-indigo-600 text-white' : 'border border-gray-300 text-gray-700' }}">Completed</a>
                <a href="{{ route('events.management', ['tab' => 'cancelled']) }}" class="rounded-md px-3 py-2 text-sm font-medium {{ $activeTab === 'cancelled' ? 'bg-indigo-600 text-white' : 'border border-gray-300 text-gray-700' }}">Cancelled</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
                        <tr><th class="px-5 py-3">Event</th><th class="px-5 py-3">Schedule</th><th class="px-5 py-3">Scope</th><th class="px-5 py-3">Status</th><th class="px-5 py-3 text-right">Actions</th></tr>
                    </thead>
                    <tbody id="event-rows" class="divide-y divide-gray-100">
                    @forelse($events as $event)
                        <tr data-search="{{ strtolower($event->title.' '.($event->venue_name ?? '').' '.$event->status->value) }}">
                            <td class="px-5 py-4"><div class="font-semibold text-gray-900">{{ $event->title }}</div><div class="mt-1 text-xs text-gray-500">{{ $event->category?->name ?? 'Uncategorized' }} @if($event->venue_name) · {{ $event->venue_name }} @endif</div></td>
                            <td class="whitespace-nowrap px-5 py-4 text-gray-600"><div>{{ $event->starts_at?->timezone($event->timezone ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}</div><div class="text-xs text-gray-400">to {{ $event->ends_at?->timezone($event->timezone ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}</div></td>
                            <td class="px-5 py-4 text-gray-600">{{ $event->scope->value === 'unit' ? ($event->unit?->name ?? 'Unit') : 'Central' }}</td>
                            <td class="px-5 py-4"><span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700">{{ ucfirst($event->status->value) }}</span></td>
                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <div class="flex justify-end gap-2">
                                    @if(($event->status->value === 'draft' || ($event->status->value === 'published' && $event->starts_at?->isFuture())) && ($canManageOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $manageableUnitIds, true))))
                                        <button type="button" class="event-edit rounded-md border border-indigo-200 px-2.5 py-1.5 text-xs font-medium text-indigo-700" data-event="{{ $event->id }}">Edit</button>
                                    @endif
                                    <button type="button" class="event-details rounded-md border border-gray-300 px-2.5 py-1.5 text-xs text-gray-700" data-event="{{ $event->id }}" data-title="{{ $event->title }}" data-category="{{ $event->category?->name ?? 'Uncategorized' }}" data-start="{{ $event->starts_at?->timezone($event->timezone ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}" data-end="{{ $event->ends_at?->timezone($event->timezone ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}" data-scope="{{ $event->scope->value === 'unit' ? ($event->unit?->name ?? 'Unit') : 'Central' }}" data-status="{{ $event->status->value }}" data-report="{{ ($canViewReports || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $reportableUnitIds, true))) ? '1' : '0' }}" data-complete="{{ ($event->status->value === 'published' && ($canPublishOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $publishableUnitIds, true)))) ? '1' : '0' }}" data-cancel="{{ ($event->status->value === 'published' && ($canPublishOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $publishableUnitIds, true)))) ? '1' : '0' }}" data-attendance-audit="{{ ($canAuditAttendanceOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $auditableUnitIds, true))) ? '1' : '0' }}" data-attendance-correct="{{ ($canCorrectAttendanceOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $correctableUnitIds, true))) ? '1' : '0' }}" data-no-show="{{ ($canManageNoShowsOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $noShowManageableUnitIds, true))) ? '1' : '0' }}" data-event-ended="{{ $event->status->value === 'completed' ? '1' : '0' }}" data-start-date="{{ $event->starts_at?->format('Y-m-d') }}" data-end-date="{{ $event->ends_at?->format('Y-m-d') }}">View</button>
                                    @if($event->status->value === 'draft' && ($canManageOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $manageableUnitIds, true))))
                                        <button type="button" class="event-publish rounded-md bg-indigo-600 px-2.5 py-1.5 text-xs font-semibold text-white" data-event="{{ $event->id }}">Publish</button>
                                    @endif
                                    @if($event->status->value === 'published' && ($canPublishOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $publishableUnitIds, true))))
                                    @endif
                                    @if($event->status->value === 'published' && $event->visibility->value === 'restricted' && ($canInviteOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $inviteableUnitIds, true))))<button type="button" class="event-invite rounded-md border px-2.5 py-1.5 text-xs" data-event="{{ $event->id }}" data-scope="{{ $event->scope->value }}" data-unit="{{ $event->unit_id }}">Invitees</button>@endif
                                    @if($event->status->value === 'published' && ($canManageVolunteersOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $volunteerableUnitIds, true))))<button type="button" class="event-volunteers rounded-md border px-2.5 py-1.5 text-xs" data-event="{{ $event->id }}">Volunteers</button>@endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr id="empty-row"><td colspan="5" class="px-5 py-12 text-center text-gray-500">No events found. Create your first event to get started.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @unless($detailMode)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 px-5 py-4">
                    <p class="text-sm text-gray-500">Showing {{ $events->firstItem() ?? 0 }}–{{ $events->lastItem() ?? 0 }} of {{ $events->total() }} events</p>
                    <div>{{ $events->links() }}</div>
                </div>
            @endunless
        </section>

        <section id="create-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between"><h2 id="event-form-title" class="font-semibold text-gray-900">Create event</h2><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <form id="create-form" class="grid gap-4 md:grid-cols-2">
                <label class="block text-sm font-medium text-gray-700 md:col-span-2">Event title<input name="title" required maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label>
                <label class="block text-sm font-medium text-gray-700">Venue name<input name="venue_name" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label>
                <label class="block text-sm font-medium text-gray-700">Venue address<input name="venue_address" maxlength="5000" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label>
                <label class="block text-sm font-medium text-gray-700">Starts at<input name="starts_at" type="datetime-local" required class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label>
                <label class="block text-sm font-medium text-gray-700">Ends at<input name="ends_at" type="datetime-local" required class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label>
                <label class="block text-sm font-medium text-gray-700">Scope<select name="scope" id="event-scope" class="mt-1 block w-full rounded-lg border-gray-300 font-normal">@if($canManageOrganization)<option value="central">Central</option>@endif<option value="unit">Unit</option></select></label>
                <label id="unit-field" class="hidden text-sm font-medium text-gray-700">Unit<select name="unit_id" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"><option value="">Select unit</option>@foreach($units as $unit)@if(in_array((int) $unit->id, $manageableUnitIds, true))<option value="{{ $unit->id }}">{{ $unit->name }}</option>@endif @endforeach</select></label>
                <label class="block text-sm font-medium text-gray-700">Visibility<select name="visibility" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"><option value="public">Public</option><option value="restricted">Restricted</option></select></label>
                <label class="block text-sm font-medium text-gray-700">Category<select name="category_id" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"><option value="">Uncategorized</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
                <label class="block text-sm font-medium text-gray-700 md:col-span-2">Description<textarea name="description" rows="3" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></textarea></label>
                <div class="md:col-span-2 flex flex-wrap items-center gap-3"><button id="event-form-submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Save draft</button><p id="event-edit-notice" class="hidden text-xs text-amber-700">For published events, changes take effect immediately. Existing registrations and passes are retained.</p></div>
            </form>
        </section>

        @if($canManageOrganization)
        <section id="categories-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-gray-900">Event categories</h2>
                    <p class="mt-1 text-sm text-gray-500">Create organization-wide categories for classifying events.</p>
                </div>
                <button type="button" class="panel-close text-sm text-gray-500">Close</button>
            </div>
            <form id="category-form" class="grid gap-3 md:grid-cols-2">
                <label class="block text-sm font-medium text-gray-700">Category name
                    <input name="name" required maxlength="120" class="mt-1 block w-full rounded-lg border-gray-300 font-normal" placeholder="e.g. Cultural, Sports, Meeting">
                </label>
                <label class="block text-sm font-medium text-gray-700">Description
                    <input name="description" maxlength="5000" class="mt-1 block w-full rounded-lg border-gray-300 font-normal" placeholder="Optional description">
                </label>
                <div class="md:col-span-2"><button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Add category</button></div>
            </form>
            <div class="mt-5 border-t border-gray-100 pt-4">
                <h3 class="mb-2 text-sm font-semibold text-gray-800">Available categories</h3>
                <ul id="category-list" class="divide-y divide-gray-100 rounded-lg border border-gray-100">
                    @forelse($categories as $category)
                        <li class="px-3 py-2 text-sm text-gray-700" data-category-id="{{ $category->id }}">{{ $category->name }} @if($category->is_system)<span class="ml-1 text-xs text-gray-400">System</span>@endif</li>
                    @empty
                        <li class="px-3 py-2 text-sm text-gray-500">No categories yet.</li>
                    @endforelse
                </ul>
            </div>
        </section>
        @endif

        <section id="scan-panel" class="hidden rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="mb-5 flex items-center justify-between"><div><h2 class="font-semibold text-gray-900">Attendance scan</h2><p class="mt-1 text-sm text-gray-500">Only volunteers assigned to the event can record attendance.</p></div><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <form id="scan-form" class="space-y-4">
                <input type="hidden" name="action" id="scan-action" value="entry">
                <label class="block text-sm font-semibold text-gray-700">Pass QR token<input name="token" required autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Scan or enter the pass token" class="mt-1 block w-full rounded-xl border-gray-300 px-3 py-3 text-base font-normal"></label>
                <div class="grid grid-cols-2 gap-3" role="group" aria-label="Attendance action">
                    <button type="button" id="scan-action-exit" data-scan-action="exit" aria-pressed="false" class="flex min-h-14 items-center justify-center gap-2 rounded-xl border-2 border-rose-200 bg-rose-50 px-4 py-3 text-base font-bold text-rose-700 transition hover:bg-rose-100"><span aria-hidden="true">↗</span> Exit</button>
                    <button type="button" id="scan-action-entry" data-scan-action="entry" aria-pressed="true" class="flex min-h-14 items-center justify-center gap-2 rounded-xl border-2 border-emerald-600 bg-emerald-600 px-4 py-3 text-base font-bold text-white shadow-sm transition hover:bg-emerald-700"><span aria-hidden="true">↘</span> Entry</button>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <label class="w-32 text-sm font-semibold text-gray-700">Quantity<input name="quantity" type="number" min="1" max="65535" value="1" inputmode="numeric" class="mt-1 block w-full rounded-xl border-gray-300 px-3 py-3 text-base font-normal"></label>
                    <button type="submit" class="min-h-12 flex-1 rounded-xl bg-indigo-600 px-5 py-3 text-base font-bold text-white shadow-sm transition hover:bg-indigo-700">Record attendance</button>
                </div>
            </form>
        </section>

        <section id="invite-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-semibold text-gray-900">Invitees and audience</h2><p class="mt-1 text-sm text-gray-500">Manage individual invitations, audience groups and invitee classifications.</p></div><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <input type="hidden" id="invite-event-id">
            <div class="mb-5 flex flex-wrap gap-2 border-b border-gray-200 pb-3" role="tablist" aria-label="Invitee management">
                <button type="button" class="invite-tab rounded-md border px-3 py-2 text-sm font-medium" data-tab="participants" role="tab" aria-selected="false">Invitee list</button>
                <button type="button" class="invite-tab rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white" data-tab="individual" role="tab" aria-selected="true">Individual invite</button>
                <button type="button" class="invite-tab rounded-md border px-3 py-2 text-sm font-medium" data-tab="audience" role="tab" aria-selected="false">Audience groups</button>
            </div>
            <div id="invite-tab-individual" class="space-y-4" role="tabpanel">
                <form id="individual-invite-form" class="grid grid-cols-1 items-end gap-3 md:grid-cols-12">
                    <label class="min-w-0 text-sm font-medium text-gray-700 md:col-span-3">Invitee kind<select name="participant_type" id="participant-kind" class="mt-1 block w-full rounded-lg border-gray-300"><option value="member">Organization member</option><option value="guest">External guest</option></select></label>
                    <div class="min-w-0 md:col-span-3">
                        <div class="mb-1 flex items-center justify-between gap-2"><label for="invitee-type" class="text-sm font-medium text-gray-700">Invitee classification</label>
                            @if($canManageOrganization)<button type="button" id="open-custom-type-modal" class="text-xs font-semibold text-sky-700 hover:text-sky-900">Add classification</button>@endif
                        </div>
                        <select name="invitee_type_id" id="invitee-type" required class="block w-full rounded-lg border-gray-300"></select>
                    </div>
                    <div id="member-invite-fields" class="min-w-0 md:col-span-4">
                        <div class="w-full min-w-0">
                            @include('member::components.member-search-picker', ['id' => 'event-invite-member-search', 'endpoint' => '/api/v1/events/members/search', 'label' => 'Search members', 'placeholder' => 'Name, email, phone or membership number'])
                        </div>
                        <input type="hidden" name="member_id" id="selected-member-id">
                    </div>
                    <div class="min-w-0 md:col-span-2">
                        <button type="submit" id="send-individual-invitation" class="flex w-full items-center justify-center gap-2 rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-sky-800 disabled:cursor-not-allowed disabled:opacity-60">
                            <span id="invite-submit-spinner" class="hidden h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" aria-hidden="true"></span>
                            <span id="invite-submit-label">Add Invitee</span>
                        </button>
                    </div>
                    <div id="selected-member-details" class="hidden min-w-0 rounded-lg border border-sky-100 bg-sky-50/60 p-3 md:col-span-12">
                        <div class="mb-2 flex items-center justify-between gap-2"><p class="text-sm font-semibold text-gray-900">Selected organization member</p><span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">Existing member</span></div>
                        <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
                            <div><dt class="text-xs font-medium text-gray-500">Name</dt><dd id="selected-member-name" class="mt-0.5 font-medium text-gray-900">—</dd></div>
                            <div><dt class="text-xs font-medium text-gray-500">Membership number</dt><dd id="selected-member-number" class="mt-0.5 text-gray-900">—</dd></div>
                            <div><dt class="text-xs font-medium text-gray-500">Email</dt><dd id="selected-member-email" class="mt-0.5 break-all text-gray-900">—</dd></div>
                            <div><dt class="text-xs font-medium text-gray-500">Phone</dt><dd id="selected-member-phone" class="mt-0.5 text-gray-900">—</dd></div>
                            <div><dt class="text-xs font-medium text-gray-500">Unit</dt><dd id="selected-member-unit" class="mt-0.5 text-gray-900">—</dd></div>
                        </dl>
                        <p class="mt-2 text-xs text-gray-500">Member details are retrieved from the Member module and cannot be edited here.</p>
                    </div>
                    <div id="guest-invite-fields" class="hidden min-w-0 md:col-span-12">
                        <div class="grid gap-3 rounded-lg border border-gray-200 bg-gray-50/60 p-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label class="text-sm font-medium text-gray-700">Guest name<input name="name" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Email<input name="email" type="email" maxlength="254" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Phone<input name="phone" maxlength="40" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Company<input name="company" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Designation<input name="designation" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Pass capacity / group size<input name="capacity" type="number" min="1" max="1000" value="1" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label id="guest-unit-field" class="hidden text-sm font-medium text-gray-700">Unit for Unit Guest<select name="unit_id" id="guest-unit" class="mt-1 block w-full rounded-lg border-gray-300"></select></label>
                        </div>
                    </div>
                    <p class="text-xs text-gray-500 md:col-span-12">Adding an invitee does not send an email or issue a pass. Send invitation emails from the Invitee List when ready.</p>
                </form>
                <div id="recent-invitee-confirmation" class="hidden rounded-lg border border-green-200 bg-green-50 p-4" role="status" aria-live="polite">
                    <div class="flex items-start gap-3">
                        <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-green-100 text-sm font-bold text-green-700">✓</span>
                        <div class="min-w-0 flex-1"><p class="text-sm font-semibold text-green-900">Invitee added successfully</p><div id="recent-invitee-details" class="mt-1 text-sm text-green-900"></div></div>
                        <button type="button" id="dismiss-recent-invitee" class="text-xs font-medium text-green-800 underline">Dismiss</button>
                    </div>
                </div>
            </div>
            @if($canManageOrganization)
                <div id="custom-type-modal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/50 p-4" role="dialog" aria-modal="true" aria-labelledby="custom-type-modal-title">
                    <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl">
                        <div class="flex items-start justify-between gap-3"><div><h3 id="custom-type-modal-title" class="text-lg font-semibold text-gray-900">Add invitee classification</h3><p class="mt-1 text-sm text-gray-500">Create an organization-specific classification for external guests.</p></div><button type="button" id="close-custom-type-modal" class="rounded-md px-2 py-1 text-gray-500 hover:bg-gray-100" aria-label="Close">✕</button></div>
                        <form id="custom-type-form" class="mt-4 space-y-3">
                            <label class="block text-sm font-medium text-gray-700">Classification name<input name="name" required maxlength="100" placeholder="e.g. Special Guest" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"></label>
                            <p id="custom-type-feedback" class="hidden text-xs" role="status" aria-live="polite"></p>
                            <div class="flex justify-end gap-2"><button type="button" id="cancel-custom-type-modal" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700">Cancel</button><button type="submit" id="custom-type-submit" class="rounded-lg bg-sky-700 px-4 py-2 text-sm font-semibold text-white">Add classification</button></div>
                        </form>
                    </div>
                </div>
            @endif
            <div id="invite-tab-audience" class="hidden space-y-4">
                <div class="audience-selection-controls">
                    <label class="text-sm font-medium text-gray-700">Audience group<select id="audience-type" class="mt-1 block w-full rounded-lg border-gray-300"><option value="all_members">All members</option><option value="specific_unit">Specific unit</option><option value="central_committee">Central committee members</option><option value="all_unit_committees">All unit committee members</option><option value="specific_unit_committee">Specific unit committee</option><option value="all_committees">All committee members</option><option value="specific_designation">Specific designation</option></select></label>
                    <label id="audience-selection-field" class="hidden text-sm font-medium text-gray-700">Select group<select id="audience-selection-id" class="mt-1 block w-full rounded-lg border-gray-300"></select></label>
                    <div class="audience-selection-action"><button type="button" id="add-audience-selection" class="w-full rounded-lg border px-3 py-2 text-sm font-medium">Add group</button></div>
                </div>
                <div><h3 class="text-sm font-semibold text-gray-900">Selected audience groups</h3><div class="mt-2 overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Audience group</th><th class="w-16 px-3 py-2 text-right">Action</th></tr></thead><tbody id="audience-selection-list" class="divide-y divide-gray-100"><tr><td colspan="2" class="px-3 py-3 text-gray-500">No groups selected.</td></tr></tbody></table></div></div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div id="audience-member-search-wrap">@include('member::components.member-search-picker', ['id' => 'event-audience-member-search', 'endpoint' => '/api/v1/events/members/search', 'label' => 'Find member to exclude', 'placeholder' => 'Search members to exclude'])</div>
                    <div><h3 class="text-sm font-semibold text-gray-900">Individual exclusions</h3><div class="mt-2 overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Member</th><th class="w-16 px-3 py-2 text-right">Action</th></tr></thead><tbody id="override-list" class="divide-y divide-gray-100"><tr><td colspan="2" class="px-3 py-3 text-gray-500">No individual exclusions.</td></tr></tbody></table></div></div>
                </div>
                <div class="flex flex-wrap gap-2"><button type="button" id="save-audience" class="rounded-lg border px-4 py-2 text-sm font-semibold">Save audience</button></div>
                <p id="audience-count" class="text-sm text-gray-500"></p>
            </div>
            <div id="invite-tab-participants" class="hidden">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold text-gray-900">Event invitees</h3><div class="flex flex-wrap items-center gap-2"><button type="button" id="send-bulk-invitations" disabled class="rounded-md bg-sky-700 px-3 py-1.5 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">Send Invitations (<span id="selected-invitee-count">0</span>)</button><button type="button" id="refresh-participants" class="rounded-md border px-3 py-1.5 text-sm">Refresh</button></div></div>
                <div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2"><input type="checkbox" id="select-all-invitees" aria-label="Select all invitees on this page"></th><th class="px-3 py-2">Invitee</th><th class="px-3 py-2">Kind</th><th class="px-3 py-2">Classification</th><th class="px-3 py-2">Invitee status</th><th class="px-3 py-2">Email status</th><th class="px-3 py-2 text-right">Actions</th></tr></thead><tbody id="participant-rows" class="divide-y divide-gray-100"><tr><td colspan="7" class="px-3 py-5 text-center text-gray-500">Loading invitees…</td></tr></tbody></table></div><div id="participant-pagination" class="mt-3 flex items-center justify-between gap-3 text-sm text-gray-600"></div>
            </div>
        </section>
        <section id="volunteer-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between"><div><h2 class="font-semibold text-gray-900">Event volunteers</h2><p class="mt-1 text-sm text-gray-500">Assign or revoke active organization members.</p></div><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <input type="hidden" id="volunteer-event-id"><div id="volunteer-member-search-wrap">
                @include('member::components.member-search-picker', ['id' => 'event-volunteer-member-search', 'endpoint' => '/api/v1/events/volunteers/members/search', 'label' => 'Search member', 'placeholder' => 'Name, email, phone or membership number'])
            </div><div class="mt-5 flex items-center justify-between"><h3 class="font-semibold text-gray-900">Assignments</h3><button type="button" id="refresh-volunteers" class="rounded-md border px-3 py-1.5 text-sm">Refresh</button></div><div id="volunteer-list" class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200"></div><div id="volunteer-pagination" class="mt-3 flex items-center justify-between gap-3 text-sm text-gray-600"></div>
        </section>
        <section id="event-overview-panel" class="hidden space-y-5" aria-live="polite">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-lg font-semibold text-gray-900">Event overview</h2><p class="mt-1 text-sm text-gray-500">Live invitation and attendance snapshot for this event.</p></div>
                <button type="button" id="refresh-event-overview" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Refresh summary</button>
            </div>
            <div id="event-overview-loading" class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-500">Loading event summary…</div>
            <div id="event-overview-content" class="hidden space-y-5">
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Total invitees</p><p id="overview-total-participants" class="mt-2 text-2xl font-bold text-gray-900">—</p></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Active passes</p><p id="overview-active-passes" class="mt-2 text-2xl font-bold text-gray-900">—</p></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Currently inside</p><p id="overview-currently-inside" class="mt-2 text-2xl font-bold text-emerald-700">—</p></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Not yet checked in</p><p id="overview-not-checked-in" class="mt-2 text-2xl font-bold text-amber-700">—</p></article>
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Invitee status</h3><div id="overview-status-breakdown" class="mt-4 space-y-3"><p class="text-sm text-gray-500">No status data available.</p></div></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Attendance snapshot</h3><dl class="mt-4 divide-y divide-gray-100 text-sm"><div class="flex justify-between gap-3 py-3"><dt class="text-gray-600">Entry movements</dt><dd id="overview-entry-movements" class="font-semibold text-gray-900">—</dd></div><div class="flex justify-between gap-3 py-3"><dt class="text-gray-600">Exit movements</dt><dd id="overview-exit-movements" class="font-semibold text-gray-900">—</dd></div><div class="flex justify-between gap-3 py-3"><dt class="text-gray-600">Never scanned active passes</dt><dd id="overview-never-scanned" class="font-semibold text-gray-900">—</dd></div><div class="flex justify-between gap-3 py-3"><dt class="text-gray-600">Remaining active capacity</dt><dd id="overview-remaining-capacity" class="font-semibold text-gray-900">—</dd></div></dl></article>
                </div>
            </div>
            <div id="event-overview-error" class="hidden rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800" role="alert"></div>
        </section>
        <section id="event-reports-panel" class="hidden space-y-5" aria-live="polite">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-lg font-semibold text-gray-900">Event report</h2><p id="event-report-subtitle" class="mt-1 text-sm text-gray-500">Registration, pass and attendance summary.</p></div>
                <button type="button" id="refresh-event-report" class="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Refresh report</button>
            </div>
            <div id="event-report-loading" class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-500">Loading event report…</div>
            <div id="event-report-content" class="hidden space-y-5">
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Total invitees</p><p id="report-total-invitees" class="mt-2 text-2xl font-bold text-gray-900">—</p></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Registered</p><p id="report-registered" class="mt-2 text-2xl font-bold text-gray-900">—</p></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Active passes</p><p id="report-active-passes" class="mt-2 text-2xl font-bold text-gray-900">—</p></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-4"><p class="text-xs font-medium uppercase tracking-wide text-gray-500">Currently inside</p><p id="report-currently-inside" class="mt-2 text-2xl font-bold text-emerald-700">—</p></article>
                </div>
                <div class="grid gap-4 lg:grid-cols-2">
                    <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Registration status</h3><div id="report-registration-breakdown" class="mt-4 space-y-3"></div></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Pass summary</h3><dl id="report-pass-summary" class="mt-3 divide-y divide-gray-100 text-sm"></dl></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Attendance summary</h3><dl id="report-attendance-summary" class="mt-3 divide-y divide-gray-100 text-sm"></dl></article>
                    <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Data quality</h3><dl id="report-data-quality" class="mt-3 divide-y divide-gray-100 text-sm"></dl></article>
                </div>
                <article class="rounded-xl border border-gray-200 bg-white p-5"><h3 class="font-semibold text-gray-900">Report notes</h3><ul id="report-notes" class="mt-3 list-disc space-y-1 pl-5 text-sm text-gray-600"></ul><p id="report-generated-at" class="mt-4 text-xs text-gray-400"></p></article>
            </div>
            <div id="event-report-error" class="hidden rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800" role="alert"></div>
        </section>
        <section id="event-details-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between"><h2 class="font-semibold text-gray-900">Event details</h2><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <div class="mb-5 flex flex-wrap gap-2">
                <button type="button" id="details-edit" class="hidden rounded-md border border-indigo-200 px-3 py-2 text-sm text-indigo-700 hover:bg-indigo-50">Edit event</button>
                <button type="button" id="details-report" class="hidden rounded-md border border-gray-300 px-3 py-2 text-sm hover:bg-gray-50">View report</button>
                <button type="button" id="details-attendance" class="hidden rounded-md border border-indigo-200 px-3 py-2 text-sm text-indigo-700 hover:bg-indigo-50">Attendance management</button>
                <button type="button" id="details-complete" class="hidden rounded-md border border-emerald-200 px-3 py-2 text-sm text-emerald-700 hover:bg-emerald-50">Mark as Completed</button>
                <button type="button" id="details-cancel" class="hidden rounded-md border border-red-200 px-3 py-2 text-sm text-red-700 hover:bg-red-50">Cancel event</button>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><p class="text-xs text-gray-500">Event</p><p id="details-title" class="mt-1 font-semibold text-gray-900"></p></div>
                <div><p class="text-xs text-gray-500">Category</p><p id="details-category" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Starts</p><p id="details-start" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Ends</p><p id="details-end" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Scope</p><p id="details-scope" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Status</p><p id="details-status" class="mt-1 text-sm text-gray-800"></p></div>
            </div>
            <div id="details-report-content" class="mt-4 hidden max-h-96 overflow-auto rounded-lg bg-gray-50 p-4 text-xs text-gray-700"></div>
        </section>
        <section id="attendance-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm" aria-live="polite">
            <div class="mb-5 border-b border-gray-200">
                <nav class="flex gap-2 overflow-x-auto" aria-label="Attendance sections">
                    <button type="button" class="attendance-subtab is-active whitespace-nowrap rounded-t-lg border-b-2 border-indigo-600 px-4 py-3 text-sm font-semibold text-indigo-700" data-attendance-tab="management">Attendance Management</button>
                    @if($canAuditAttendanceOrganization || $auditableUnitIds !== [])<button type="button" class="attendance-subtab whitespace-nowrap rounded-t-lg border-b-2 border-transparent px-4 py-3 text-sm font-medium text-gray-600" data-attendance-tab="scans">Scan History</button>@endif
                    <button type="button" class="attendance-subtab whitespace-nowrap rounded-t-lg border-b-2 border-transparent px-4 py-3 text-sm font-medium text-gray-600" data-attendance-tab="no-shows">No-show management</button>
                </nav>
            </div>
            <div id="attendance-main-page" data-attendance-content="management">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3"><h3 class="font-semibold text-gray-900">Attended invitees</h3><div class="flex items-center gap-2"><button type="button" id="export-attendance-list" class="rounded-md border border-indigo-200 px-3 py-2 text-sm text-indigo-700">Export Excel</button><button type="button" id="refresh-attendance-list" class="rounded-md border px-3 py-2 text-sm">Refresh</button></div></div>
                <form id="attendance-list-filters" class="attendance-filter-grid mb-3 grid items-end gap-2">
                    <label class="text-xs font-medium text-gray-700">Action<select name="action" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"><option value="">All actions</option><option value="entry">In</option><option value="exit">Out</option></select></label>
                    <fieldset class="rounded-lg border border-gray-300 px-2 pb-1"><legend class="px-1 text-xs font-medium text-gray-600">Event date range</legend><div class="flex items-center gap-2"><input name="from" type="date" id="attendance-date-from" class="min-w-0 w-1/2 border-0 p-1 text-sm focus:ring-0"><span class="text-xs text-gray-400">to</span><input name="to" type="date" id="attendance-date-to" class="min-w-0 w-1/2 border-0 p-1 text-sm focus:ring-0"></div></fieldset>
                    <label class="text-xs font-medium text-gray-700">Unit<select name="unit_id" id="attendance-unit-filter" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"><option value="">All units</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->name }}</option>@endforeach</select></label>
                    <label class="text-xs font-medium text-gray-700">Pass ID<input name="pass_id" type="number" min="1" class="mt-1 block w-full rounded-lg border-gray-300 text-sm" placeholder="Any pass"></label>
                    <div class="attendance-filter-actions"><button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-600 text-white" title="Apply filters" aria-label="Apply filters">⌕</button><button type="reset" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border text-gray-600" title="Clear filters" aria-label="Clear filters">↺</button></div>
                    <label class="relative text-xs font-medium text-gray-700 xl:col-span-2">Search invitee <input id="attendance-invitee-search" type="search" autocomplete="off" class="mt-1 block w-full rounded-lg border-gray-300 text-sm" placeholder="Type at least 2 characters to search by name or pass ID"><input type="hidden" name="participant_id" id="attendance-selected-participant"><div id="attendance-invitee-suggestions" class="absolute z-30 mt-1 hidden max-h-60 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg"></div></label>
                </form>
                <div class="overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Invitee</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Pass</th><th class="px-3 py-2">Pax allowed</th><th class="px-3 py-2">Pax attended</th><th class="px-3 py-2">Time</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Action</th></tr></thead><tbody id="attendance-invitee-rows"><tr><td colspan="8" class="px-3 py-5 text-center text-gray-500">Select an event to load attendance.</td></tr></tbody></table></div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm"><span id="attendance-invitee-meta" class="text-gray-500"></span><div class="flex items-center gap-2"><label class="text-xs text-gray-500">Rows <select id="attendance-page-size" class="rounded border-gray-300 py-1 text-xs"><option>25</option><option>50</option><option>100</option></select></label><button type="button" id="attendance-list-prev" class="rounded-md border px-3 py-1.5" disabled>Previous</button><button type="button" id="attendance-list-next" class="rounded-md border px-3 py-1.5" disabled>Next</button></div></div>
                <p class="mt-2 text-xs text-gray-400">For named attendee rosters, Pax attended counts unique attendees who have checked in. For quantity-only passes, it shows current occupancy.</p>
            </div>
            @if($canAuditAttendanceOrganization || $auditableUnitIds !== [])
            <div id="attendance-audit-section" class="hidden" data-attendance-content="scans">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold text-gray-900">Scan history</h3><div class="flex items-center gap-2"><button type="button" id="export-attendance-scans" class="rounded-md border border-indigo-200 px-3 py-1.5 text-sm text-indigo-700">Export Excel</button><button type="button" id="refresh-attendance-audit" class="rounded-md border px-3 py-1.5 text-sm">Refresh history</button></div></div>
                <form id="attendance-audit-filters" class="attendance-audit-filter-grid mb-3 grid items-end gap-2"><label class="text-xs font-medium text-gray-700">Action<select name="action" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"><option value="">All actions</option><option value="entry">Entry</option><option value="exit">Exit</option></select></label><label class="text-xs font-medium text-gray-700">From<input name="from" type="date" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"></label><label class="text-xs font-medium text-gray-700">To<input name="to" type="date" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"></label><label class="text-xs font-medium text-gray-700">Pass ID<input name="pass_id" type="number" min="1" class="mt-1 block w-full rounded-lg border-gray-300 text-sm" placeholder="Any pass"></label><div class="attendance-audit-filter-actions"><button type="submit" class="inline-flex h-10 w-10 items-center justify-center rounded-lg bg-indigo-600 text-white" title="Apply filters" aria-label="Apply filters">⌕</button><button type="reset" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border text-gray-600" title="Clear filters" aria-label="Clear filters">↺</button></div></form>
                <div class="overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Time</th><th class="px-3 py-2">Action</th><th class="px-3 py-2">Attendee / participant</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Pass</th><th class="px-3 py-2">Quantity</th><th class="px-3 py-2">Scanned by</th></tr></thead><tbody id="attendance-scan-rows"><tr><td colspan="7" class="px-3 py-5 text-center text-gray-500">Select an event to load attendance history.</td></tr></tbody></table></div>
                <div class="mt-3 flex items-center justify-between text-sm"><span id="attendance-scan-meta" class="text-gray-500"></span><div class="flex gap-2"><button type="button" id="attendance-scan-prev" class="rounded-md border px-3 py-1.5" disabled>Previous</button><button type="button" id="attendance-scan-next" class="rounded-md border px-3 py-1.5" disabled>Next</button></div></div>
            </div>
            @endif
            <div id="attendance-no-show-page" class="hidden" data-attendance-content="no-shows"><div class="mb-3 flex items-center justify-between gap-3"><div><h3 class="font-semibold text-gray-900">No-show management</h3><p class="mt-1 text-sm text-gray-500">Invitees with no recorded attendance.</p></div><div class="flex items-center gap-2"><button type="button" id="export-no-shows" class="rounded-md border border-indigo-200 px-3 py-2 text-sm text-indigo-700">Export Excel</button><button type="button" id="refresh-no-shows" class="rounded-md border px-3 py-2 text-sm">Refresh</button></div></div><div class="mb-3 max-w-xs"><label class="text-xs font-medium text-gray-700">Unit<select id="no-show-unit-filter" class="mt-1 block w-full rounded-lg border-gray-300 text-sm"><option value="">All units</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->name }}</option>@endforeach</select></label></div><div class="overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Invitee</th><th class="px-3 py-2">Unit</th><th class="px-3 py-2">Type</th><th class="px-3 py-2">Pass</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Action</th></tr></thead><tbody id="no-show-list"><tr><td colspan="6" class="px-3 py-4 text-sm text-gray-500">Select an event to load participants.</td></tr></tbody></table></div><div class="mt-3 flex items-center justify-between text-sm"><span id="no-show-meta" class="text-gray-500"></span><div class="flex gap-2"><button type="button" id="no-show-prev" class="rounded-md border px-3 py-1.5" disabled>Previous</button><button type="button" id="no-show-next" class="rounded-md border px-3 py-1.5" disabled>Next</button></div></div></div>
            @if($canCorrectAttendanceOrganization || $correctableUnitIds !== [])
            <div id="attendance-correction-modal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="attendance-correction-title"><div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-5 shadow-xl">
                <div class="mb-4 flex items-center justify-between"><div><h3 id="attendance-correction-title" class="font-semibold text-gray-900">Manual attendance correction</h3><p id="attendance-correction-for" class="mt-1 text-sm text-gray-500"></p></div><button type="button" id="close-attendance-correction" class="rounded-md border px-3 py-1.5 text-sm">Close</button></div>
                <p class="mb-3 text-sm text-gray-500">Corrections are recorded in the audit trail. Provide a reason of at least 10 characters.</p>
                <form id="attendance-correction-form" class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm text-gray-700 md:col-span-2">Pass<select name="pass_id" id="attendance-correction-pass" required class="mt-1 block w-full rounded-lg border-gray-300"><option value="">Loading event passes…</option></select></label>
                    <label class="text-sm text-gray-700">Correction type<select id="attendance-correction-type" class="mt-1 block w-full rounded-lg border-gray-300"><option value="quantity">Correct pass occupancy</option><option value="attendee">Correct individual attendee</option></select></label>
                    <label id="attendance-correction-quantity-field" class="text-sm text-gray-700">Correct number currently inside<input name="current_inside" type="number" min="0" required class="mt-1 block w-full rounded-lg border-gray-300"></label>
                    <label id="attendance-correction-attendee-field" class="hidden text-sm text-gray-700">Attendee<select name="attendee_id" id="attendance-correction-attendee" class="mt-1 block w-full rounded-lg border-gray-300"><option value="">Select attendee</option></select></label>
                    <label id="attendance-correction-status-field" class="hidden text-sm text-gray-700">Corrected status<select name="status" class="mt-1 block w-full rounded-lg border-gray-300"><option value="inside">Inside</option><option value="outside">Outside</option></select></label>
                    <label class="text-sm text-gray-700 md:col-span-2">Reason<textarea name="reason" required minlength="10" maxlength="1000" rows="2" class="mt-1 block w-full rounded-lg border-gray-300" placeholder="Explain why this correction is required"></textarea></label>
                    <div class="md:col-span-2"><button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Save correction</button></div>
                </form>
                <div class="mt-5 border-t border-gray-100 pt-4"><h4 class="mb-2 text-sm font-semibold">Correction history</h4><div id="attendance-invitee-correction-history" class="divide-y divide-gray-100 rounded-lg border"><p class="px-3 py-3 text-sm text-gray-500">No correction history loaded.</p></div></div>
            </div></div>
            @endif
        </section>
        <section id="result-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><div class="mb-3 flex items-center justify-between"><h2 id="result-title" class="font-semibold text-gray-900">Details</h2><button type="button" class="panel-close text-sm text-gray-500">Close</button></div><pre id="result-content" class="max-h-96 overflow-auto rounded-lg bg-gray-50 p-4 text-xs text-gray-700"></pre></section>
    </main>

    <style>
        /* Keep all attendance filters and actions on one compact desktop row. */
        .events-page #attendance-list-filters.attendance-filter-grid {
            display: grid;
            grid-template-columns: repeat(14, minmax(0, 1fr));
            align-items: end;
            gap: 10px;
        }
        .events-page #attendance-list-filters > label,
        .events-page #attendance-list-filters > fieldset,
        .events-page #attendance-list-filters > div { min-width: 0; }
        .events-page #attendance-list-filters > label { grid-column: span 2; }
        .events-page #attendance-list-filters > fieldset { grid-column: span 4; }
        .events-page #attendance-list-filters > div { grid-column: span 2; }
        .events-page #attendance-list-filters input,
        .events-page #attendance-list-filters select { min-width: 0; max-width: 100%; }
        .events-page #attendance-list-filters .attendance-filter-actions {
            display: flex;
            align-items: end;
            gap: 6px;
        }
        @media (max-width: 1279px) {
            .events-page #attendance-list-filters.attendance-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .events-page #attendance-list-filters > label,
            .events-page #attendance-list-filters > fieldset,
            .events-page #attendance-list-filters > div { grid-column: span 1; }
            .events-page #attendance-list-filters > fieldset { grid-column: span 2; }
        }
        @media (max-width: 639px) {
            .events-page #attendance-list-filters.attendance-filter-grid { grid-template-columns: minmax(0, 1fr); }
            .events-page #attendance-list-filters > label,
            .events-page #attendance-list-filters > fieldset,
            .events-page #attendance-list-filters > div { grid-column: span 1; }
        }

        /* Scan history filters: compact single-row layout matching attendance management. */
        .events-page #attendance-audit-filters.attendance-audit-filter-grid {
            display: grid;
            grid-template-columns: repeat(10, minmax(0, 1fr));
            align-items: end;
            gap: 10px;
        }
        .events-page #attendance-audit-filters > label,
        .events-page #attendance-audit-filters > div { min-width: 0; grid-column: span 2; }
        .events-page #attendance-audit-filters input,
        .events-page #attendance-audit-filters select { min-width: 0; max-width: 100%; }
        .events-page #attendance-audit-filters .attendance-audit-filter-actions {
            display: flex;
            align-items: end;
            gap: 6px;
        }
        @media (max-width: 1023px) {
            .events-page #attendance-audit-filters.attendance-audit-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 639px) {
            .events-page #attendance-audit-filters.attendance-audit-filter-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        /* Keep audience type, group and action aligned on one row on desktop. */
        .events-page #invite-tab-audience .audience-selection-controls {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 150px;
            align-items: end;
            gap: 12px;
        }
        .events-page #invite-tab-audience .audience-selection-controls > label { min-width: 0; }
        .events-page #invite-tab-audience .audience-selection-action { min-width: 0; }
        @media (max-width: 767px) {
            .events-page #invite-tab-audience .audience-selection-controls {
                grid-template-columns: minmax(0, 1fr);
            }
        }
        .events-page button { cursor: pointer; transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease; }
        /* Event identity header and six-item sticky workspace navigation. */
        .events-page .event-hero { min-height: 220px; }
        .events-page .event-hero-pattern {
            opacity: .16;
            background-image: radial-gradient(circle at 1px 1px, #fff 1px, transparent 0);
            background-size: 22px 22px;
        }
        .events-page .event-workspace-nav {
            position: sticky;
            top: 68px;
            z-index: 19;
            border-top: 1px solid #e2e8f0;
            background: rgba(255, 255, 255, .97);
            -webkit-backdrop-filter: blur(12px);
            backdrop-filter: blur(12px);
            box-shadow: 0 5px 14px rgba(15, 23, 42, .06);
        }
        .events-page .event-workspace-nav-inner {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 6px;
            min-width: 0;
            padding: 9px 12px;
        }
        .events-page .workspace-tab {
            display: inline-flex;
            min-width: 0;
            min-height: 42px;
            align-items: center;
            justify-content: center;
            padding: 9px 10px;
            border: 1px solid transparent;
            border-radius: 8px;
            background: transparent;
            color: #475569;
            font-size: 13px;
            font-weight: 650;
            line-height: 1.2;
            white-space: nowrap;
        }
        .events-page .workspace-tab:hover { background: #eff6ff; color: #176da8; }
        .events-page .workspace-tab.is-active {
            border-color: #176da8;
            background: #176da8;
            color: #fff;
            box-shadow: 0 2px 5px rgba(23, 109, 168, .18);
        }
        .events-page .workspace-tab:focus-visible {
            outline: 3px solid rgba(23, 109, 168, .28);
            outline-offset: 2px;
        }
        @media (max-width: 767px) {
            .events-page .event-workspace-nav-inner {
                display: flex;
                overflow-x: auto;
                overscroll-behavior-x: contain;
                scrollbar-width: thin;
                -webkit-overflow-scrolling: touch;
            }
            .events-page .workspace-tab { flex: 0 0 auto; min-width: 104px; }
            .events-page .event-workspace-nav { top: 64px; }
        }
        @media (max-width: 480px) {
            .events-page .event-hero { min-height: 250px; }
            .events-page .event-workspace-nav-inner { padding-right: 10px; padding-left: 10px; }
        }
        .events-page button:not(:disabled):hover { box-shadow: 0 1px 3px rgba(15, 23, 42, .10); }
        .events-page button:disabled { cursor: not-allowed; opacity: .6; }
        .events-page .event-details:hover, .events-page .event-invite:hover, .events-page .event-volunteers:hover { background-color: #f3f4f6; border-color: #9ca3af; }
        .events-page .event-publish:hover { background-color: #4338ca; }
        /* Keep Events forms visually consistent with the organization admin pages. */
        .events-page #create-form input,
        .events-page #create-form select,
        .events-page #create-form textarea,
        .events-page #category-form input,
        .events-page #scan-form input,
        .events-page #scan-form select,
        .events-page #event-search {
            box-sizing: border-box;
            display: block;
            width: 100%;
            min-height: 44px;
            padding: 10px 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            background-color: #fff;
            color: #111827;
            font-family: inherit;
            font-size: 14px;
            font-weight: 400;
            line-height: 1.45;
        }
        .events-page #create-form textarea {
            min-height: 104px;
            resize: vertical;
        }
        .events-page #create-form input:focus,
        .events-page #create-form select:focus,
        .events-page #create-form textarea:focus,
        .events-page #category-form input:focus,
        .events-page #scan-form input:focus,
        .events-page #scan-form select:focus,
        .events-page #event-search:focus {
            border-color: #6366f1;
            outline: 0;
            box-shadow: 0 0 0 3px rgb(99 102 241 / 15%);
        }
        .events-page input::placeholder,
        .events-page textarea::placeholder {
            color: #9ca3af;
            font-weight: 400;
            opacity: 1;
        }
        .events-page #event-search {
            max-width: 18rem;
        }
        @media (max-width: 639px) {
            .events-page #event-search { max-width: none; }
        }
    </style>

    <script>
    (() => {
        const csrf = document.getElementById('events-csrf-token')?.value || document.querySelector('meta[name="csrf-token"]')?.content || '';
        const organizationTimezone = @json($organization->timezone ?: 'Asia/Kolkata');
        const detailMode = @json($detailMode);
        const detailEventId = @json($selectedEvent?->id);
        const requestedWorkspaceTab = @json(request()->query('tab', 'overview'));
        const localDateTimeToUtcIso = (value, timeZone) => {
            if (!value) throw new Error('Please enter both event date and time values.');
            const [datePart, timePart] = value.split('T');
            const [year, month, day] = datePart.split('-').map(Number);
            const [hour, minute] = timePart.split(':').map(Number);
            const desiredWallTime = Date.UTC(year, month - 1, day, hour, minute, 0);
            const formatter = new Intl.DateTimeFormat('en-GB', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' });
            let utcMilliseconds = desiredWallTime;
            for (let attempt = 0; attempt < 4; attempt++) {
                const parts = Object.fromEntries(formatter.formatToParts(new Date(utcMilliseconds)).filter(part => part.type !== 'literal').map(part => [part.type, Number(part.value)]));
                const representedWallTime = Date.UTC(parts.year, parts.month - 1, parts.day, parts.hour, parts.minute, parts.second);
                const adjustment = desiredWallTime - representedWallTime;
                utcMilliseconds += adjustment;
                if (adjustment === 0) break;
            }
            return new Date(utcMilliseconds).toISOString();
        };
        const utcIsoToLocalDateTime = (value, timeZone) => {
            if (!value) return '';
            const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
                timeZone, year: 'numeric', month: '2-digit', day: '2-digit',
                hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
            }).formatToParts(new Date(value)).filter(part => part.type !== 'literal').map(part => [part.type, part.value]));
            return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
        };
        const feedback = document.getElementById('feedback');
        const showMessage = (message, error = false) => { feedback.textContent = message; feedback.className = `rounded-lg border px-4 py-3 text-sm ${error ? 'border-red-200 bg-red-50 text-red-800' : 'border-green-200 bg-green-50 text-green-800'}`; };
        const request = async (url, method = 'GET', data = null) => {
            const options = { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, ...(data ? {'Content-Type': 'application/json'} : {}) }, credentials: 'same-origin' };
            if (data) options.body = JSON.stringify(data);
            const response = await fetch(url, options);
            const body = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(body.message || Object.values(body.errors || {}).flat().join(' ') || `Request failed (${response.status})`);
            return body;
        };
        const showPanel = id => { document.querySelectorAll('#create-panel,#categories-panel,#scan-panel,#result-panel,#invite-panel,#volunteer-panel,#event-details-panel,#event-overview-panel,#event-reports-panel,#attendance-panel').forEach(panel => panel.classList.add('hidden')); document.getElementById(id).classList.remove('hidden'); };
        const createForm = document.getElementById('create-form');
        const createButton = document.getElementById('open-create');
        let editingEventId = null;
        let originalEventVisibility = null;
        const setEventFormMode = (editing, eventRecord = null) => {
            editingEventId = editing ? eventRecord.id : null;
            originalEventVisibility = editing ? eventRecord.visibility : null;
            createForm.reset();
            document.getElementById('event-form-title').textContent = editing ? 'Edit event' : 'Create event';
            document.getElementById('event-form-submit').textContent = editing ? 'Save changes' : 'Save draft';
            document.getElementById('event-edit-notice').classList.toggle('hidden', !editing || eventRecord.status !== 'published');
            if (!editing) {
                document.getElementById('unit-field').classList.toggle('hidden', createForm.elements.scope.value !== 'unit');
                return;
            }
            for (const field of ['title','venue_name','venue_address','scope','visibility','description','category_id','unit_id']) {
                if (createForm.elements[field]) createForm.elements[field].value = eventRecord[field] ?? '';
            }
            createForm.elements.starts_at.value = utcIsoToLocalDateTime(eventRecord.starts_at, organizationTimezone);
            createForm.elements.ends_at.value = utcIsoToLocalDateTime(eventRecord.ends_at, organizationTimezone);
            document.getElementById('unit-field').classList.toggle('hidden', eventRecord.scope !== 'unit');
        };
        if (createButton) createButton.addEventListener('click', () => { setEventFormMode(false); showPanel('create-panel'); });
        document.querySelectorAll('.event-edit').forEach(button => button.addEventListener('click', async () => {
            button.disabled = true;
            try {
                const result = await request(`/api/v1/events/${button.dataset.event}`);
                setEventFormMode(true, result.data);
                showPanel('create-panel');
            } catch (error) {
                showMessage(error.message, true);
            } finally {
                button.disabled = false;
            }
        }));
        const categoryButton = document.getElementById('open-categories');
        if (categoryButton) categoryButton.addEventListener('click', () => showPanel('categories-panel'));
        const scanButton = document.getElementById('open-scan');
        if (scanButton) scanButton.addEventListener('click', () => showPanel('scan-panel'));
        document.querySelectorAll('.panel-close').forEach(button => button.addEventListener('click', () => button.closest('section').classList.add('hidden')));
        document.getElementById('event-scope').addEventListener('change', event => document.getElementById('unit-field').classList.toggle('hidden', event.target.value !== 'unit'));
        document.getElementById('event-search').addEventListener('input', event => { const term = event.target.value.toLowerCase(); document.querySelectorAll('#event-rows tr[data-search]').forEach(row => row.classList.toggle('hidden', !row.dataset.search.includes(term))); });
        createForm.addEventListener('submit', async event => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const data = Object.fromEntries(form.entries());
            data.category_id = data.category_id ? Number(data.category_id) : null;
            data.unit_id = data.unit_id ? Number(data.unit_id) : null;
            data.starts_at = localDateTimeToUtcIso(data.starts_at, organizationTimezone);
            data.ends_at = localDateTimeToUtcIso(data.ends_at, organizationTimezone);
            data.timezone = organizationTimezone;
            if (editingEventId && originalEventVisibility === 'public' && data.visibility === 'restricted'
                && !confirm('Changing this event to Restricted will stop new public registrations. Existing registrations and issued passes will remain. Continue?')) return;
            const submitButton = document.getElementById('event-form-submit');
            submitButton.disabled = true;
            try {
                if (editingEventId) {
                    await request(`/api/v1/events/${editingEventId}`, 'PUT', data);
                    showMessage('Event updated successfully. Refreshing the event list.');
                } else {
                    await request('/api/v1/events', 'POST', data);
                    showMessage('Event draft created. Refreshing the event list.');
                }
                window.location.reload();
            } catch (error) {
                showMessage(error.message, true);
            } finally {
                submitButton.disabled = false;
            }
        });
        const categoryForm = document.getElementById('category-form');
        if (categoryForm) categoryForm.addEventListener('submit', async event => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const data = Object.fromEntries(form.entries());
            try {
                const result = await request('/api/v1/events/categories', 'POST', data);
                const category = result.data;
                const option = document.createElement('option');
                option.value = category.id;
                option.textContent = category.name;
                const categorySelect = document.querySelector('select[name="category_id"]');
                categorySelect.append(option);
                categorySelect.value = String(category.id);
                const item = document.createElement('li');
                item.className = 'px-3 py-2 text-sm text-gray-700';
                item.dataset.categoryId = category.id;
                item.textContent = category.name;
                const list = document.getElementById('category-list');
                const empty = list.querySelector('li:not([data-category-id])');
                if (empty && empty.textContent.includes('No categories yet')) empty.remove();
                list.append(item);
                event.currentTarget.reset();
                showMessage('Category created successfully. It is now available in the event form.');
            } catch (error) {
                showMessage(error.message, true);
            }
        });

        const scanActionInput = document.getElementById('scan-action');
        const setScanAction = action => {
            scanActionInput.value = action;
            const exitButton = document.getElementById('scan-action-exit');
            const entryButton = document.getElementById('scan-action-entry');
            const selectedClasses = action === 'entry'
                ? ['border-emerald-600', 'bg-emerald-600', 'text-white', 'shadow-sm']
                : ['border-rose-600', 'bg-rose-600', 'text-white', 'shadow-sm'];
            const idleClasses = action === 'entry'
                ? ['border-rose-200', 'bg-rose-50', 'text-rose-700']
                : ['border-emerald-200', 'bg-emerald-50', 'text-emerald-700'];
            exitButton.className = 'flex min-h-14 items-center justify-center gap-2 rounded-xl border-2 px-4 py-3 text-base font-bold transition hover:brightness-95 ' + (action === 'exit' ? selectedClasses.join(' ') : idleClasses.join(' '));
            entryButton.className = 'flex min-h-14 items-center justify-center gap-2 rounded-xl border-2 px-4 py-3 text-base font-bold transition hover:brightness-95 ' + (action === 'entry' ? selectedClasses.join(' ') : idleClasses.join(' '));
            exitButton.setAttribute('aria-pressed', String(action === 'exit'));
            entryButton.setAttribute('aria-pressed', String(action === 'entry'));
        };
        document.querySelectorAll('[data-scan-action]').forEach(button => button.addEventListener('click', () => setScanAction(button.dataset.scanAction)));
        document.getElementById('scan-form').addEventListener('submit', async event => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const data = Object.fromEntries(form.entries());
            data.quantity = Number(data.quantity);
            const submitButton = event.currentTarget.querySelector('[type="submit"]');
            submitButton.disabled = true;
            submitButton.textContent = 'Recording…';
            try {
                const result = await request('/api/v1/events/attendance/scan', 'POST', data);
                showMessage('Attendance recorded successfully.');
                document.getElementById('result-title').textContent = 'Scan result';
                document.getElementById('result-content').textContent = JSON.stringify(result.data || result, null, 2);
                showPanel('result-panel');
                event.currentTarget.reset();
                setScanAction('entry');
            } catch (error) {
                showMessage(error.message, true);
            } finally {
                submitButton.disabled = false;
                submitButton.textContent = 'Record attendance';
            }
        });
        document.querySelectorAll('.event-publish').forEach(button => button.addEventListener('click', async () => { if (!confirm('Publish this event?')) return; try { await request(`/api/v1/events/${button.dataset.event}/publish`, 'POST', {}); window.location.reload(); } catch (error) { showMessage(error.message, true); } }));
        let activeDetailsEvent = null;
        const loadEventOverview = async () => {
            const loading = document.getElementById('event-overview-loading');
            const content = document.getElementById('event-overview-content');
            const errorBox = document.getElementById('event-overview-error');
            if (!detailEventId) return;
            loading.classList.remove('hidden'); content.classList.add('hidden'); errorBox.classList.add('hidden');
            try {
                const response = await request(`/api/v1/events/${detailEventId}/report`);
                const data = response.data || response;
                const participants = data.participants || {};
                const passes = data.passes || {};
                const attendance = data.attendance || {};
                const statuses = data.registrations?.by_status || participants.by_status || {};
                const total = Number(participants.total || 0);
                const activePasses = Number(passes.active || 0);
                const currentlyInside = Number(passes.currently_inside || 0);
                const notCheckedIn = Math.max(0, activePasses - Number(passes.distinct_passes_scanned || 0));
                const set = (id, value) => { const node = document.getElementById(id); if (node) node.textContent = Number(value || 0).toLocaleString(); };
                set('overview-total-participants', total); set('overview-active-passes', activePasses);
                set('overview-currently-inside', currentlyInside); set('overview-not-checked-in', notCheckedIn);
                set('overview-entry-movements', attendance.entry_movements); set('overview-exit-movements', attendance.exit_movements);
                set('overview-never-scanned', passes.never_scanned); set('overview-remaining-capacity', passes.remaining_capacity);
                const labels = {invited:'Invited', registered:'Registered', cancelled:'Cancelled', no_show:'No-show'};
                const rows = Object.entries(statuses).filter(([, count]) => Number(count) > 0);
                const breakdown = document.getElementById('overview-status-breakdown');
                breakdown.innerHTML = rows.length ? rows.map(([key, count]) => {
                    const value = Number(count || 0); const percent = total ? Math.min(100, Math.round(value / total * 100)) : 0;
                    return `<div><div class="mb-1 flex justify-between gap-3 text-sm"><span class="text-gray-600">${escapeHtml(labels[key] || key.replaceAll('_',' '))}</span><strong class="text-gray-900">${value.toLocaleString()}</strong></div><div class="h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-sky-600" style="width:${percent}%"></div></div></div>`;
                }).join('') : '<p class="text-sm text-gray-500">No invitee status data available yet.</p>';
                loading.classList.add('hidden'); content.classList.remove('hidden');
            } catch (error) {
                loading.classList.add('hidden'); errorBox.textContent = error.message || 'Unable to load event summary.'; errorBox.classList.remove('hidden');
            }
        };
        const loadEventReport = async () => {
            const loading = document.getElementById('event-report-loading');
            const content = document.getElementById('event-report-content');
            const errorBox = document.getElementById('event-report-error');
            if (!detailEventId) return;
            loading.classList.remove('hidden'); content.classList.add('hidden'); errorBox.classList.add('hidden');
            try {
                const response = await request(`/api/v1/events/${detailEventId}/report`);
                const data = response.data || response;
                const participants = data.participants || {};
                const registrations = data.registrations || {};
                const passes = data.passes || {};
                const attendance = data.attendance || {};
                const quality = data.data_quality || {};
                const number = value => Number(value || 0).toLocaleString();
                const set = (id, value) => { const node = document.getElementById(id); if (node) node.textContent = number(value); };
                set('report-total-invitees', participants.total);
                set('report-registered', registrations.registered);
                set('report-active-passes', passes.active);
                set('report-currently-inside', passes.currently_inside);
                const statusLabels = {invited:'Invited', registered:'Registered', cancelled:'Cancelled', no_show:'No-show'};
                const statusRows = Object.entries(registrations.by_status || participants.by_status || {});
                const total = Number(participants.total || 0);
                document.getElementById('report-registration-breakdown').innerHTML = statusRows.length ? statusRows.map(([key, count]) => {
                    const value = Number(count || 0); const pct = total ? Math.min(100, Math.round(value / total * 100)) : 0;
                    return `<div><div class="mb-1 flex justify-between gap-3 text-sm"><span class="text-gray-600">${escapeHtml(statusLabels[key] || key.replaceAll('_',' '))}</span><strong class="text-gray-900">${number(value)}</strong></div><div class="h-2 overflow-hidden rounded-full bg-gray-100"><div class="h-full rounded-full bg-sky-600" style="width:${pct}%"></div></div></div>`;
                }).join('') : '<p class="text-sm text-gray-500">No registration data available.</p>';
                const renderRows = (id, rows) => { document.getElementById(id).innerHTML = rows.map(([label, value]) => `<div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">${escapeHtml(label)}</dt><dd class="text-right font-medium text-gray-900">${escapeHtml(String(value))}</dd></div>`).join(''); };
                renderRows('report-pass-summary', [['Total passes', number(passes.total)], ['Active passes', number(passes.active)], ['Revoked passes', number(passes.revoked)], ['Expired passes', number(passes.expired)], ['Active capacity', number(passes.active_capacity)], ['Remaining capacity', number(passes.remaining_capacity)], ['Never scanned', number(passes.never_scanned)], ['Individual attendees registered', number(passes.registered_individual_attendees)]]);
                renderRows('report-attendance-summary', [['Entry movements', number(attendance.entry_movements)], ['Exit movements', number(attendance.exit_movements)], ['Total scan records', number(attendance.scan_records_total)], ['Entry quantity', number(attendance.entry_quantity_total)], ['Exit quantity', number(attendance.exit_quantity_total)], ['Individual attendees currently inside', number(passes.individual_attendees_currently_inside)]]);
                renderRows('report-data-quality', [['Passes with individual rosters', number(quality.passes_with_individual_rosters)], ['Occupancy mismatches', number(quality.passes_with_occupancy_mismatch)], ['Reconciliation', quality.occupancy_reconciliation === 'consistent' ? 'Consistent' : 'Review required']]);
                document.getElementById('report-notes').innerHTML = (data.notes || []).map(note => `<li>${escapeHtml(note)}</li>`).join('');
                document.getElementById('report-generated-at').textContent = data.generated_at ? `Generated ${new Date(data.generated_at).toLocaleString()}` : '';
                document.getElementById('event-report-subtitle').textContent = data.event?.title ? `Report for ${data.event.title}` : 'Registration, pass and attendance summary.';
                loading.classList.add('hidden'); content.classList.remove('hidden');
            } catch (error) {
                loading.classList.add('hidden'); errorBox.textContent = error.message || 'Unable to load event report.'; errorBox.classList.remove('hidden');
            }
        };
        document.getElementById('refresh-event-report')?.addEventListener('click', loadEventReport);
        document.getElementById('refresh-event-overview')?.addEventListener('click', () => loadEventOverview());
        document.querySelectorAll('.event-details').forEach(button => button.addEventListener('click', () => {
            if (!detailMode) {
                window.location.href = `/organization/events/${button.dataset.event}`;
                return;
            }
            activeDetailsEvent = button.dataset.event;
            const editProxy = document.querySelector(`.event-edit[data-event="${button.dataset.event}"]`);
            document.getElementById('details-edit').classList.toggle('hidden', !editProxy);
            ['title','category','start','end','scope','status'].forEach(key => document.getElementById(`details-${key}`).textContent = button.dataset[key] || '—');
            document.getElementById('details-report').classList.toggle('hidden', button.dataset.report !== '1');
            document.getElementById('details-attendance').classList.toggle('hidden', !['1'].includes(button.dataset.attendanceAudit) && !['1'].includes(button.dataset.attendanceCorrect) && !['1'].includes(button.dataset.noShow));
            document.getElementById('details-cancel').classList.toggle('hidden', button.dataset.cancel !== '1');
            document.getElementById('details-complete').classList.toggle('hidden', button.dataset.complete !== '1');
            document.getElementById('details-report-content').classList.add('hidden');
            showPanel('event-details-panel');
        }));
        document.getElementById('details-edit')?.addEventListener('click', () => {
            document.querySelector(`.event-edit[data-event="${activeDetailsEvent}"]`)?.click();
        });
        document.getElementById('details-complete')?.addEventListener('click', async () => {
            if (!activeDetailsEvent || !confirm('Mark this event as completed? Attendance scanning and all attendance changes will be locked. This action cannot be undone from the normal event screen.')) return;
            try { await request(`/api/v1/events/${activeDetailsEvent}/complete`, 'POST', {}); window.location.reload(); }
            catch (error) { showMessage(error.message, true); }
        });
        let activeAttendanceEvent = null;
        let attendancePage = 1;
        let attendanceLastPage = 1;
        let attendanceParticipants = [];
        let attendanceCanAudit = false;
        let attendanceCanCorrect = false;
        let attendanceCanNoShow = false;
        let attendanceEventEnded = false;
        let attendanceListPage = 1;
        let noShowPage = 1;
        let attendanceDateMin = null;
        let attendanceDateMax = null;
        const attendanceRows = document.getElementById('attendance-scan-rows');
        const loadAttendanceScans = async (page = 1) => {
            if (!attendanceCanAudit || !attendanceRows) return;
            const form = new FormData(document.getElementById('attendance-audit-filters'));
            const params = new URLSearchParams({page: String(page), per_page: '25'});
            for (const [key, value] of form.entries()) if (String(value).trim()) params.set(key, value);
            attendanceRows.innerHTML = '<tr><td colspan="6" class="px-3 py-5 text-center text-gray-500">Loading attendance history…</td></tr>';
            const result = await request(`/api/v1/events/${activeAttendanceEvent}/attendance/scans?${params.toString()}`);
            const rows = result.data || [];
            attendancePage = result.meta?.current_page || page;
            attendanceLastPage = result.meta?.last_page || 1;
            attendanceRows.innerHTML = rows.length ? rows.map(scan => `<tr><td class="whitespace-nowrap px-3 py-2">${escapeHtml(scan.scanned_at ? new Date(scan.scanned_at).toLocaleString() : '—')}</td><td class="px-3 py-2"><span class="rounded-full px-2 py-1 text-xs ${scan.action === 'entry' ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-700'}">${escapeHtml(scan.action)}</span></td><td class="px-3 py-2">${escapeHtml(scan.attendee?.name || scan.pass?.participant?.name || '—')}<div class="text-xs text-gray-500">${escapeHtml(scan.attendee?.category || scan.pass?.participant?.participant_type || '')}</div></td><td class="px-3 py-2">${escapeHtml(scan.pass?.participant?.member?.unit?.name || '—')}</td><td class="px-3 py-2">${scan.pass?.id ?? '—'}</td><td class="px-3 py-2">${scan.quantity ?? 1}</td><td class="px-3 py-2">${escapeHtml(scan.scanner?.name || '—')}</td></tr>`).join('') : '<tr><td colspan="7" class="px-3 py-5 text-center text-gray-500">No attendance scans match these filters.</td></tr>';
            document.getElementById('attendance-scan-meta').textContent = `${result.meta?.total || 0} scan record(s) · Page ${attendancePage} of ${attendanceLastPage}`;
            document.getElementById('attendance-scan-prev').disabled = attendancePage <= 1;
            document.getElementById('attendance-scan-next').disabled = attendancePage >= attendanceLastPage;
        };
        const loadAttendanceParticipants = async () => {
            const firstPage = await request(`/api/v1/events/${activeAttendanceEvent}/participants?per_page=100&page=1`);
            attendanceParticipants = firstPage.data?.data || firstPage.data || [];
            const lastPage = Number(firstPage.meta?.last_page || 1);
            for (let page = 2; page <= lastPage; page++) {
                const result = await request(`/api/v1/events/${activeAttendanceEvent}/participants?per_page=100&page=${page}`);
                attendanceParticipants.push(...(result.data?.data || result.data || []));
            }
            const passOptions = attendanceParticipants.filter(p => p.pass).map(p => `<option value="${p.pass.id}">Pass #${p.pass.id} · ${escapeHtml(p.member?.user?.name || p.name || p.email || `Participant ${p.id}`)} · ${p.pass.current_inside || 0}/${p.pass.capacity} inside</option>`);
            const passSelect = document.getElementById('attendance-correction-pass');
            if (passSelect) passSelect.innerHTML = passOptions.length ? '<option value="">Select pass</option>' + passOptions.join('') : '<option value="">No issued passes available</option>';
            renderNoShowParticipants();
            renderCorrectionAttendees();
            renderAttendanceInvitees();
        };
        const renderAttendanceInvitees = () => {
            const tbody = document.getElementById('attendance-invitee-rows'); if (!tbody) return;
            const f = Object.fromEntries(new FormData(document.getElementById('attendance-list-filters')).entries());
            const rows = attendanceParticipants.filter(p => {
                const pass=p.pass; if (!pass) return false; const a=pass.attendees||[];
                const attended=a.filter(x => Number(x.entry_count||0)>0 || x.status==='inside');
                if (!(Number(pass.attendance_scans_count||0)>0 || Number(pass.current_inside||0)>0 || attended.length)) return false;
                const name=p.member?.user?.name||p.name||p.email||`Participant ${p.id}`;
                const latest=[...a].sort((x,y)=>new Date(Math.max(new Date(y.last_entered_at||0).getTime(),new Date(y.last_exited_at||0).getTime()))-new Date(Math.max(new Date(x.last_entered_at||0).getTime(),new Date(x.last_exited_at||0).getTime())))[0];
                const time=latest?(latest.status==='inside'?latest.last_entered_at:(latest.last_exited_at||latest.last_entered_at)):pass.latest_attendance_scan?.scanned_at||null; const action=latest?(latest.status==='inside'?'entry':'exit'):(Number(pass.current_inside||0)>0?'entry':'exit');
                const memberUnit=p.member?.unit_id||p.member?.unit?.id||p.unit_id||'';
                if(f.participant_id&&String(p.id)!==String(f.participant_id)) return false;
                if(f.unit_id&&String(memberUnit)!==String(f.unit_id)) return false;
                if(f.pass_id&&String(pass.id)!==String(f.pass_id)) return false; if(f.action&&action!==f.action) return false;
                if(f.from&&time&&new Date(time)<new Date(`${f.from}T00:00:00`)) return false; if(f.to&&time&&new Date(time)>new Date(`${f.to}T23:59:59`)) return false;
                p._attendance={name,attended: a.length?attended.length:'—',time,action}; return true;
            });
            const pageSize=Number(document.getElementById('attendance-page-size')?.value||25); const pages=Math.max(1,Math.ceil(rows.length/pageSize)); attendanceListPage=Math.min(attendanceListPage,pages); const visible=rows.slice((attendanceListPage-1)*pageSize,attendanceListPage*pageSize);
            tbody.innerHTML=visible.length?visible.map(p=>{const d=p._attendance;const inside=d.action==='entry';return `<tr><td class="px-3 py-3"><div class="font-medium">${escapeHtml(d.name)}</div><div class="text-xs text-gray-500">${escapeHtml(p.email||p.member?.user?.email||p.participant_type||'')}</div></td><td class="px-3 py-3">${escapeHtml(p.member?.unit?.name || '—')}</td><td class="px-3 py-3">#${p.pass.id}</td><td class="px-3 py-3">${p.pass.capacity??'—'}</td><td class="px-3 py-3">${d.attended}</td><td class="whitespace-nowrap px-3 py-3">${d.time?escapeHtml(new Date(d.time).toLocaleString()):'—'}</td><td class="px-3 py-3"><span class="rounded-full px-2 py-1 text-xs ${inside?'bg-green-50 text-green-700':'bg-slate-100 text-slate-700'}">${inside?'In':'Out'}</span></td><td class="px-3 py-3 text-right">${attendanceCanCorrect?`<button type="button" class="open-attendance-correction h-8 w-8 rounded-md border" title="Correct attendance" aria-label="Correct attendance for ${escapeHtml(d.name)}" data-pass="${p.pass.id}" data-participant="${p.id}">✎</button>`:'—'}</td></tr>`}).join(''):'<tr><td colspan="8" class="px-3 py-5 text-center text-gray-500">No attended invitees match these filters.</td></tr>';
            document.getElementById('attendance-invitee-meta').textContent=`${rows.length} attended invitee(s) · Page ${attendanceListPage} of ${pages}`;
            document.getElementById('attendance-list-prev').disabled=attendanceListPage<=1; document.getElementById('attendance-list-next').disabled=attendanceListPage>=pages;
            tbody.querySelectorAll('.open-attendance-correction').forEach(b=>b.addEventListener('click',()=>openAttendanceCorrection(b.dataset.pass,b.dataset.participant)));
        };
        const openAttendanceCorrection = async (passId, participantId) => {
            const p=attendanceParticipants.find(x=>String(x.id)===String(participantId)); const name=p?.member?.user?.name||p?.name||p?.email||`Participant ${participantId}`;
            document.getElementById('attendance-correction-for').textContent=`Correction for ${name} · Pass #${passId}`;
            const select=document.getElementById('attendance-correction-pass'); if(select){select.value=String(passId);select.dispatchEvent(new Event('change'));}
            const modal=document.getElementById('attendance-correction-modal');modal?.classList.remove('hidden');modal?.classList.add('flex');
            const history=document.getElementById('attendance-invitee-correction-history');history.innerHTML='<p class="px-3 py-3 text-sm text-gray-500">Loading correction history…</p>';
            try{const r=await request(`/api/v1/events/${activeAttendanceEvent}/attendance/corrections`);const all=r.data?.data||r.data||[];const list=all.filter(c=>String(c.event_pass_id)===String(passId));history.innerHTML=list.length?list.map(c=>`<div class="px-3 py-3 text-sm"><div class="flex justify-between gap-2"><strong>${c.before_attendee_status?`Attendee #${c.event_pass_attendee_id}`:`Pass #${c.event_pass_id}`}</strong><span class="text-xs text-gray-500">${escapeHtml(c.corrected_at?new Date(c.corrected_at).toLocaleString():'')}</span></div><p>${c.before_attendee_status?`${escapeHtml(c.before_attendee_status)} → ${escapeHtml(c.after_attendee_status)}`:`${c.before_inside} → ${c.after_inside} inside`}</p><p class="text-xs text-gray-500">${escapeHtml(c.reason)} · ${escapeHtml(c.corrector?.name||'Authorized user')}</p></div>`).join(''):'<p class="px-3 py-3 text-sm text-gray-500">No previous corrections for this invitee.</p>'}catch(e){history.textContent=e.message;}
        };
        const closeAttendanceCorrection=()=>{const m=document.getElementById('attendance-correction-modal');m?.classList.add('hidden');m?.classList.remove('flex')};
        document.getElementById('close-attendance-correction')?.addEventListener('click',closeAttendanceCorrection);
        document.getElementById('attendance-correction-modal')?.addEventListener('click',e=>{if(e.target.id==='attendance-correction-modal')closeAttendanceCorrection()});
        const activateAttendanceTab = tab => { document.querySelectorAll('.attendance-subtab').forEach(b=>{const active=b.dataset.attendanceTab===tab;b.classList.toggle('is-active',active);b.classList.toggle('border-indigo-600',active);b.classList.toggle('text-indigo-700',active);b.classList.toggle('border-transparent',!active);b.classList.toggle('text-gray-600',!active)});document.querySelectorAll('[data-attendance-content]').forEach(p=>p.classList.toggle('hidden',p.dataset.attendanceContent!==tab));if(tab==='scans'&&attendanceCanAudit)loadAttendanceScans(1).catch(e=>showMessage(e.message,true));if(tab==='no-shows')renderNoShowParticipants();};
        document.querySelectorAll('.attendance-subtab').forEach(b=>b.addEventListener('click',()=>activateAttendanceTab(b.dataset.attendanceTab)));
        document.getElementById('attendance-list-prev')?.addEventListener('click',()=>{attendanceListPage--;renderAttendanceInvitees()});
        document.getElementById('attendance-list-next')?.addEventListener('click',()=>{attendanceListPage++;renderAttendanceInvitees()});
        document.getElementById('attendance-page-size')?.addEventListener('change',()=>{attendanceListPage=1;renderAttendanceInvitees()});
        document.getElementById('no-show-prev')?.addEventListener('click',()=>{noShowPage--;renderNoShowParticipants()});
        document.getElementById('no-show-next')?.addEventListener('click',()=>{noShowPage++;renderNoShowParticipants()});
        document.getElementById('attendance-invitee-search')?.addEventListener('input',e=>{const q=e.target.value.trim().toLowerCase();const box=document.getElementById('attendance-invitee-suggestions');document.getElementById('attendance-selected-participant').value='';if(q.length<2){box.classList.add('hidden');renderAttendanceInvitees();return;}const matches=attendanceParticipants.filter(p=>p.pass&&(String(p.member?.user?.name||p.name||p.email||'').toLowerCase().includes(q)||String(p.pass.id).includes(q))).slice(0,12);box.innerHTML=matches.length?matches.map(p=>`<button type="button" class="block w-full border-b px-3 py-2 text-left text-sm hover:bg-gray-50" data-participant="${p.id}"><span class="font-medium">${escapeHtml(p.member?.user?.name||p.name||p.email||`Participant ${p.id}`)}</span><span class="ml-2 text-xs text-gray-500">Pass #${p.pass.id}</span></button>`).join(''):'<p class="px-3 py-2 text-sm text-gray-500">No matching invitees.</p>';box.classList.remove('hidden');box.querySelectorAll('button[data-participant]').forEach(b=>b.addEventListener('click',()=>{const p=attendanceParticipants.find(x=>String(x.id)===b.dataset.participant);e.target.value=p?.member?.user?.name||p?.name||p?.email||'';document.getElementById('attendance-selected-participant').value=b.dataset.participant;box.classList.add('hidden');attendanceListPage=1;renderAttendanceInvitees()}));});
        document.getElementById('attendance-unit-filter')?.addEventListener('change',()=>{attendanceListPage=1;renderAttendanceInvitees()});
        document.addEventListener('click',e=>{if(!e.target.closest('#attendance-invitee-search')&&!e.target.closest('#attendance-invitee-suggestions'))document.getElementById('attendance-invitee-suggestions')?.classList.add('hidden')});
        document.getElementById('attendance-list-filters')?.addEventListener('submit',e=>{e.preventDefault();renderAttendanceInvitees()});
        document.getElementById('attendance-list-filters')?.addEventListener('reset',()=>setTimeout(renderAttendanceInvitees,0));
        document.getElementById('refresh-attendance-list')?.addEventListener('click',()=>loadAttendanceParticipants().catch(e=>showMessage(e.message,true)));
        document.getElementById('refresh-no-shows')?.addEventListener('click',()=>loadAttendanceParticipants().catch(e=>showMessage(e.message,true)));
        const renderCorrectionAttendees = () => {
            const passId = document.getElementById('attendance-correction-pass')?.value;
            const participant = attendanceParticipants.find(p => String(p.pass?.id) === String(passId));
            const attendees = participant?.pass?.attendees || [];
            const select = document.getElementById('attendance-correction-attendee');
            const quantityInput = document.querySelector('#attendance-correction-form [name="current_inside"]');
            if (quantityInput) quantityInput.value = participant?.pass?.current_inside ?? 0;
            if (select) select.innerHTML = attendees.length ? '<option value="">Select attendee</option>' + attendees.map(a => `<option value="${a.id}">${escapeHtml(a.name)} · ${escapeHtml(a.status)}</option>`).join('') : '<option value="">No individual roster on this pass</option>';
            const typeSelect = document.getElementById('attendance-correction-type');
            if (typeSelect) {
                const quantityOption = typeSelect.querySelector('option[value="quantity"]');
                quantityOption.disabled = attendees.length > 0;
                typeSelect.value = attendees.length > 0 ? 'attendee' : 'quantity';
                typeSelect.dispatchEvent(new Event('change'));
            }
        };
        const excelXmlEscape = value => String(value ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
        const downloadExcelSheet = (filename, headers, rows) => {
            const cell = value => `<Cell><Data ss:Type="String">${excelXmlEscape(value)}</Data></Cell>`;
            const xmlRows = [headers, ...rows].map(row => `<Row>${row.map(cell).join('')}</Row>`).join('');
            const xml = `<?xml version="1.0"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Worksheet ss:Name="${excelXmlEscape(filename.slice(0,31))}"><Table>${xmlRows}</Table></Worksheet></Workbook>`;
            const blob = new Blob([ '\uFEFF', xml ], {type:'application/vnd.ms-excel;charset=utf-8'});
            const url = URL.createObjectURL(blob); const link = document.createElement('a'); link.href = url; link.download = `${filename}-${new Date().toISOString().slice(0,10)}.xls`; document.body.appendChild(link); link.click(); link.remove(); URL.revokeObjectURL(url);
        };
        const attendanceExportRows = () => {
            const f = Object.fromEntries(new FormData(document.getElementById('attendance-list-filters')).entries());
            return attendanceParticipants.filter(p => {
                const pass=p.pass; if (!pass) return false; const a=pass.attendees||[]; const attended=a.filter(x => Number(x.entry_count||0)>0 || x.status==='inside');
                if (!(Number(pass.attendance_scans_count||0)>0 || Number(pass.current_inside||0)>0 || attended.length)) return false;
                const name=p.member?.user?.name||p.name||p.email||`Participant ${p.id}`;
                const latest=[...a].sort((x,y)=>new Date(Math.max(new Date(y.last_entered_at||0).getTime(),new Date(y.last_exited_at||0).getTime()))-new Date(Math.max(new Date(x.last_entered_at||0).getTime(),new Date(x.last_exited_at||0).getTime())))[0];
                const time=latest?(latest.status==='inside'?latest.last_entered_at:(latest.last_exited_at||latest.last_entered_at)):pass.latest_attendance_scan?.scanned_at||null; const action=latest?(latest.status==='inside'?'entry':'exit'):(Number(pass.current_inside||0)>0?'entry':'exit');
                const unitId=p.member?.unit_id||p.member?.unit?.id||p.unit_id||'';
                if(f.participant_id&&String(p.id)!==String(f.participant_id)) return false; if(f.unit_id&&String(unitId)!==String(f.unitId||f.unit_id)) return false; if(f.pass_id&&String(pass.id)!==String(f.pass_id)) return false; if(f.action&&action!==f.action) return false;
                if(f.from&&time&&new Date(time)<new Date(`${f.from}T00:00:00`)) return false; if(f.to&&time&&new Date(time)>new Date(`${f.to}T23:59:59`)) return false;
                p._attendance={name,attended:a.length?attended.length:'—',time,action}; return true;
            });
        };
        document.getElementById('export-attendance-list')?.addEventListener('click', () => {
            const rows = attendanceExportRows().map(p => [p._attendance.name, p.member?.unit?.name || '', p.pass?.id || '', p.pass?.capacity ?? '', p._attendance.attended, p._attendance.time ? new Date(p._attendance.time).toLocaleString() : '', p._attendance.action === 'entry' ? 'In' : 'Out']);
            downloadExcelSheet('attended-invitees', ['Invitee','Unit','Pass ID','Pax Allowed','Pax Attended','Latest Attendance Time','Status'], rows);
        });
        document.getElementById('export-no-shows')?.addEventListener('click', () => {
            const unit = document.getElementById('no-show-unit-filter')?.value || '';
            const rows = attendanceParticipants.filter(p => { const unitId=p.member?.unit_id||p.member?.unit?.id||p.unit_id||''; return (!unit||String(unitId)===String(unit))&&!['cancelled','declined','no_show','attended'].includes(p.status)&&!(Number(p.pass?.attendance_scans_count||0)>0)&&!(Number(p.pass?.current_inside||0)>0); }).map(p => [p.member?.user?.name||p.name||p.email||`Participant ${p.id}`,p.member?.unit?.name||'',p.participant_type||'',p.pass?.id||'',p.status||'']);
            downloadExcelSheet('no-show-invitees', ['Invitee','Unit','Type','Pass ID','Status'], rows);
        });
        document.getElementById('export-attendance-scans')?.addEventListener('click', async () => {
            try {
                const form = new FormData(document.getElementById('attendance-audit-filters')); const params = new URLSearchParams({per_page:'100',page:'1'}); for (const [key,value] of form.entries()) if (String(value).trim()) params.set(key,value);
                let result = await request(`/api/v1/events/${activeAttendanceEvent}/attendance/scans?${params.toString()}`); const all = [...(result.data||[])]; const last = Number(result.meta?.last_page||1);
                for (let page=2; page<=last; page++) { params.set('page',String(page)); result=await request(`/api/v1/events/${activeAttendanceEvent}/attendance/scans?${params.toString()}`); all.push(...(result.data||[])); }
                const rows = all.map(scan => [scan.scanned_at ? new Date(scan.scanned_at).toLocaleString() : '',scan.action||'',scan.attendee?.name||scan.pass?.participant?.name||'',scan.pass?.participant?.member?.unit?.name||'',scan.pass?.id||'',scan.quantity??1,scan.scanner?.name||'']);
                downloadExcelSheet('attendance-scan-history', ['Time','Action','Attendee / Participant','Unit','Pass ID','Quantity','Scanned By'], rows);
            } catch (error) { showMessage(error.message || 'Unable to export scan history.', true); }
        });
        document.getElementById('no-show-unit-filter')?.addEventListener('change', () => { noShowPage=1; renderNoShowParticipants(); });
        const renderNoShowParticipants = () => {
            const list = document.getElementById('no-show-list'); if (!list) return;
            const selectedUnit = document.getElementById('no-show-unit-filter')?.value || '';
            const eligible = attendanceParticipants.filter(p => { const unitId = p.member?.unit_id || p.member?.unit?.id || p.unit_id || ''; return (!selectedUnit || String(unitId) === String(selectedUnit)) && !['cancelled','declined','no_show','attended'].includes(p.status) && !(Number(p.pass?.attendance_scans_count || 0) > 0) && !(Number(p.pass?.current_inside || 0) > 0); });
            const pages=Math.max(1,Math.ceil(eligible.length/25)); noShowPage=Math.min(noShowPage,pages); const visible=eligible.slice((noShowPage-1)*25,noShowPage*25);
            list.innerHTML = visible.length ? visible.map(p => `<tr><td class="px-3 py-3"><div class="font-medium">${escapeHtml(p.member?.user?.name || p.name || p.email || `Participant ${p.id}`)}</div><div class="text-xs text-gray-500">${escapeHtml(p.email||'')}</div></td><td class="px-3 py-3">${escapeHtml(p.member?.unit?.name || '—')}</td><td class="px-3 py-3">${escapeHtml(p.participant_type||'—')}</td><td class="px-3 py-3">${p.pass?`#${p.pass.id}`:'—'}</td><td class="px-3 py-3">${escapeHtml(p.status||'—')}</td><td class="px-3 py-3 text-right">${attendanceCanNoShow && attendanceEventEnded ? `<button type="button" class="mark-no-show rounded-md border border-amber-200 px-3 py-1.5 text-xs font-semibold text-amber-800" data-participant="${p.id}">Mark no-show</button>` : '—'}</td></tr>`).join('') : '<tr><td colspan="6" class="px-3 py-4 text-sm text-gray-500">No eligible participants remain in this event.</td></tr>';
            document.getElementById('no-show-meta').textContent=`${eligible.length} eligible invitee(s) · Page ${noShowPage} of ${pages}`; document.getElementById('no-show-prev').disabled=noShowPage<=1; document.getElementById('no-show-next').disabled=noShowPage>=pages;
            list.querySelectorAll('.mark-no-show').forEach(button => button.addEventListener('click', async () => { const participant=attendanceParticipants.find(p=>String(p.id)===button.dataset.participant); const name=participant?.member?.user?.name||participant?.name||'this participant'; if(!confirm(`Mark ${name} as a no-show? This is allowed only after the event ends and when no attendance has been recorded.`))return; button.disabled=true; try{await request(`/api/v1/events/${activeAttendanceEvent}/participants/${button.dataset.participant}/no-show`,'POST',{});showMessage('Participant marked as a no-show.');await loadAttendanceParticipants()}catch(error){showMessage(error.message,true);button.disabled=false} }));
        };
        const openAttendanceManagement = async () => {
            const button = document.querySelector(`.event-details[data-event="${activeDetailsEvent}"]`);
            attendanceCanAudit = button?.dataset.attendanceAudit === '1';
            attendanceCanCorrect = button?.dataset.attendanceCorrect === '1';
            attendanceCanNoShow = button?.dataset.noShow === '1';
            attendanceEventEnded = button?.dataset.eventEnded === '1';
            activeAttendanceEvent = activeDetailsEvent;
            attendanceDateMin=button?.dataset.startDate||null; attendanceDateMax=button?.dataset.endDate||null;
            ['attendance-date-from','attendance-date-to'].forEach(id=>{const el=document.getElementById(id);if(el){el.min=attendanceDateMin||'';el.max=attendanceDateMax||'';}});
            document.getElementById('attendance-audit-section')?.classList.toggle('hidden', !attendanceCanAudit);
            activateAttendanceTab('management');
            showPanel('attendance-panel');
            try {
                await loadAttendanceParticipants();
                if (attendanceCanAudit) await loadAttendanceScans(1);
            } catch (error) { showMessage(error.message, true); }
        };
        const attendanceButton = document.getElementById('details-attendance');
        if (attendanceButton) attendanceButton.addEventListener('click', () => document.querySelector('.workspace-tab[data-workspace-tab="attendance"]')?.click());
        document.getElementById('attendance-audit-filters')?.addEventListener('submit', async event => { event.preventDefault(); try { await loadAttendanceScans(1); } catch (error) { showMessage(error.message, true); } });
        document.getElementById('attendance-audit-filters')?.addEventListener('reset', () => setTimeout(() => loadAttendanceScans(1).catch(error => showMessage(error.message, true)), 0));
        document.getElementById('refresh-attendance-audit')?.addEventListener('click', () => loadAttendanceScans(attendancePage).catch(error => showMessage(error.message, true)));
        document.getElementById('attendance-scan-prev')?.addEventListener('click', () => loadAttendanceScans(attendancePage - 1).catch(error => showMessage(error.message, true)));
        document.getElementById('attendance-scan-next')?.addEventListener('click', () => loadAttendanceScans(attendancePage + 1).catch(error => showMessage(error.message, true)));
        document.getElementById('attendance-correction-pass')?.addEventListener('change', renderCorrectionAttendees);
        document.getElementById('attendance-correction-type')?.addEventListener('change', event => {
            const attendeeMode = event.target.value === 'attendee';
            document.getElementById('attendance-correction-quantity-field').classList.toggle('hidden', attendeeMode);
            document.getElementById('attendance-correction-attendee-field').classList.toggle('hidden', !attendeeMode);
            document.getElementById('attendance-correction-status-field').classList.toggle('hidden', !attendeeMode);
            document.querySelector('#attendance-correction-form [name="current_inside"]').required = !attendeeMode;
            document.querySelector('#attendance-correction-form [name="attendee_id"]').required = attendeeMode;
        });
        document.getElementById('attendance-correction-form')?.addEventListener('submit', async event => {
            event.preventDefault();
            const form = new FormData(event.currentTarget);
            const passId = form.get('pass_id');
            const attendeeMode = document.getElementById('attendance-correction-type').value === 'attendee';
            const data = {reason: form.get('reason')};
            if (attendeeMode) { data.attendee_id = Number(form.get('attendee_id')); data.status = form.get('status'); }
            else data.current_inside = Number(form.get('current_inside'));
            const button = event.currentTarget.querySelector('button[type="submit"]'); button.disabled = true;
            try { await request(`/api/v1/events/${activeAttendanceEvent}/passes/${passId}/attendance-corrections`, 'POST', data); showMessage('Attendance correction saved and audited.'); closeAttendanceCorrection(); event.currentTarget.reset(); document.getElementById('attendance-correction-type').dispatchEvent(new Event('change')); await loadAttendanceParticipants(); }
            catch (error) { showMessage(error.message, true); }
            finally { button.disabled = false; }
        });
        document.getElementById('refresh-no-shows')?.addEventListener('click', () => loadAttendanceParticipants().catch(error => showMessage(error.message, true)));

        document.getElementById('details-report').addEventListener('click', () => {
            document.querySelector('.workspace-tab[data-workspace-tab="reports"]')?.click();
        });
        document.getElementById('details-cancel').addEventListener('click', async event => {
            if (!confirm('Cancel this event? Participants may be notified.')) return;
            const button = event.currentTarget; button.disabled = true; button.textContent = 'Cancelling…';
            try { await request(`/api/v1/events/${activeDetailsEvent}/cancel`, 'POST', {}); window.location.reload(); }
            catch (error) { showMessage(error.message, true); button.disabled = false; button.textContent = 'Cancel event'; }
        });
        let activeInviteEvent = null;
        let activeInviteScope = 'central';
        let activeInviteUnit = null;
        let inviteeTypes = [];
        let audienceSelections = [];
        let audienceIncludes = [];
        let audienceExcludes = [];
        const audienceLabels = {all_members:'All members',specific_unit:'Specific unit',central_committee:'Central committee',all_unit_committees:'All unit committees',specific_unit_committee:'Specific unit committee',all_committees:'All committees',specific_designation:'Specific designation'};
        const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
        const renderOverrides = () => { const list = document.getElementById('override-list'); list.innerHTML = audienceExcludes.length ? audienceExcludes.map(m => `<tr><td class="px-3 py-2 text-gray-700">${escapeHtml(m.name)}</td><td class="px-3 py-2 text-right"><button type="button" class="remove-override inline-flex h-8 w-8 items-center justify-center rounded-md text-red-600 hover:bg-red-50" data-id="${m.id}" aria-label="Remove ${escapeHtml(m.name)} from exclusions" title="Remove"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" d="M5 7h14M10 11v6m4-6v6M9 7l1-2h4l1 2m-8 0 1 14h8l1-14"/></svg></button></td></tr>`).join('') : '<tr><td colspan="2" class="px-3 py-3 text-gray-500">No individual exclusions.</td></tr>'; list.querySelectorAll('.remove-override').forEach(b => b.addEventListener('click', () => { const i = audienceExcludes.findIndex(m => String(m.id) === b.dataset.id); if (i >= 0) audienceExcludes.splice(i,1); renderOverrides(); })); };
        const renderAudienceSelections = () => { const list = document.getElementById('audience-selection-list'); list.innerHTML = audienceSelections.length ? audienceSelections.map((s,i) => `<tr><td class="px-3 py-2 text-gray-700">${escapeHtml(audienceLabels[s.audience_type])}${s.label ? ': '+escapeHtml(s.label) : ''}</td><td class="px-3 py-2 text-right"><button type="button" class="remove-audience inline-flex h-8 w-8 items-center justify-center rounded-md text-red-600 hover:bg-red-50" data-index="${i}" aria-label="Remove audience group" title="Remove"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4"><path stroke-linecap="round" d="M5 7h14M10 11v6m4-6v6M9 7l1-2h4l1 2m-8 0 1 14h8l1-14"/></svg></button></td></tr>`).join('') : '<tr><td colspan="2" class="px-3 py-3 text-gray-500">No groups selected.</td></tr>'; list.querySelectorAll('.remove-audience').forEach(b => b.addEventListener('click', () => { audienceSelections.splice(Number(b.dataset.index),1); renderAudienceSelections(); })); };
        document.addEventListener('member-search:selected', async event => {
            const {pickerId, member} = event.detail || {};
            if (!member) return;
            if (pickerId === 'event-invite-member-search') {
                document.getElementById('selected-member-id').value = member.id;
                const details = document.getElementById('selected-member-details');
                const setMemberValue = (id, value) => { document.getElementById(id).textContent = value || 'Not available'; };
                setMemberValue('selected-member-name', member.name);
                setMemberValue('selected-member-number', member.membership_number);
                setMemberValue('selected-member-email', member.email);
                setMemberValue('selected-member-phone', member.phone);
                setMemberValue('selected-member-unit', member.unit);
                details.classList.remove('hidden');
            } else if (pickerId === 'event-audience-member-search') {
                if (!audienceExcludes.some(item => Number(item.id) === Number(member.id))) audienceExcludes.push(member);
                renderOverrides();
                document.dispatchEvent(new CustomEvent('member-search:reset', {detail: {pickerId}}));
            } else if (pickerId === 'event-volunteer-member-search') {
                try {
                    const eventId = document.getElementById('volunteer-event-id').value;
                    await request(`/api/v1/events/${eventId}/volunteers`, 'POST', {user_id: member.user_id || member.id});
                    showMessage('Volunteer assigned.');
                    document.dispatchEvent(new CustomEvent('member-search:reset', {detail: {pickerId}}));
                    await loadVolunteers();
                } catch (error) {
                    showMessage(error.message, true);
                }
            }
        });
        document.addEventListener('member-search:cleared', event => {
            if (event.detail?.pickerId === 'event-invite-member-search') {
                document.getElementById('selected-member-id').value = '';
                document.getElementById('selected-member-details').classList.add('hidden');
                ['selected-member-name','selected-member-number','selected-member-email','selected-member-phone','selected-member-unit'].forEach(id => { document.getElementById(id).textContent = '—'; });
            }
        });

        const loadInviteeTypes = async (preferredTypeId = null) => {
            const result = await request('/api/v1/events/invitee-types');
            inviteeTypes = result.data || [];
            renderInviteeTypes(preferredTypeId);
        };
        const renderInviteeTypes = (preferredTypeId = null) => {
            const member = document.getElementById('participant-kind').value === 'member';
            const available = inviteeTypes.filter(type => member ? type.slug === 'internal-member' : type.slug !== 'internal-member');
            const select = document.getElementById('invitee-type');
            select.innerHTML = available.map(type => `<option value="${type.id}">${escapeHtml(type.name)}</option>`).join('');
            if (preferredTypeId && available.some(type => String(type.id) === String(preferredTypeId))) select.value = String(preferredTypeId);
            select.dispatchEvent(new Event('change'));
        };
        const loadAudienceOptions = async () => { const result = await request('/api/v1/events/audience/options'); const d = result.data; if (activeInviteScope === 'unit') { d.units = (d.units || []).filter(u => String(u.id) === String(activeInviteUnit)); d.committees = (d.committees || []).filter(c => String(c.unit_id) === String(activeInviteUnit)); } const guestUnit = document.getElementById('guest-unit'); guestUnit.innerHTML = '<option value="">Select unit</option>' + (d.units || []).map(u => `<option value="${u.id}">${escapeHtml(u.name)}</option>`).join(''); document.getElementById('invitee-type').dispatchEvent(new Event('change')); const type = document.getElementById('audience-type'); if (activeInviteScope === 'unit') [...type.options].filter(o => !['specific_unit','specific_unit_committee'].includes(o.value)).forEach(o => o.remove()); if (!d.committeeEnabled) [...type.options].filter(o => o.value.includes('committee') || o.value === 'specific_designation').forEach(o => o.remove()); type.dataset.options = JSON.stringify(d); };
        const fillAudienceSelection = () => { const type = document.getElementById('audience-type').value; const field = document.getElementById('audience-selection-field'); const select = document.getElementById('audience-selection-id'); const options = JSON.parse(document.getElementById('audience-type').dataset.options || '{}'); let items = []; if (type === 'specific_unit') items = options.units || []; if (type === 'specific_unit_committee') items = options.committees || []; if (type === 'specific_designation') items = options.designations || []; field.classList.toggle('hidden', !['specific_unit','specific_unit_committee','specific_designation'].includes(type)); select.innerHTML = items.map(i => `<option value="${i.id}">${escapeHtml(i.name)}</option>`).join(''); };
        document.getElementById('invitee-type').addEventListener('change', e => { const type = inviteeTypes.find(t => String(t.id) === e.target.value); const unitField = document.getElementById('guest-unit-field'); unitField.classList.toggle('hidden', type?.slug !== 'unit-guest'); document.getElementById('guest-unit').required = type?.slug === 'unit-guest'; });
        document.getElementById('participant-kind').addEventListener('change', event => {
            renderInviteeTypes();
            const member = event.target.value === 'member';
            document.getElementById('member-invite-fields').classList.toggle('hidden', !member);
            document.getElementById('guest-invite-fields').classList.toggle('hidden', member);
            document.querySelector('#guest-invite-fields input[name="name"]').required = !member;
            document.querySelector('#guest-invite-fields input[name="email"]').required = !member;
            if (!member) {
                document.getElementById('selected-member-id').value = '';
                document.getElementById('selected-member-details').classList.add('hidden');
                document.dispatchEvent(new CustomEvent('member-search:reset', {detail: {pickerId: 'event-invite-member-search'}}));
            }
        });
        document.getElementById('audience-type').addEventListener('change', fillAudienceSelection);
        document.getElementById('add-audience-selection').addEventListener('click', () => { const type = document.getElementById('audience-type').value; const id = document.getElementById('audience-selection-id').value; const options = JSON.parse(document.getElementById('audience-type').dataset.options || '{}'); const key = type === 'specific_unit' ? 'units' : type === 'specific_unit_committee' ? 'committees' : 'designations'; const found = (options[key] || []).find(x => String(x.id) === id); if (['specific_unit','specific_unit_committee','specific_designation'].includes(type) && !found) { showMessage('Select a valid group first.', true); return; } if (!audienceSelections.some(s => s.audience_type === type && String(s.selection_id || '') === String(id || ''))) audienceSelections.push({audience_type:type, selection_id:id ? Number(id) : null, label:found?.name || null}); renderAudienceSelections(); });
        document.getElementById('save-audience').addEventListener('click', async () => { try { await request(`/api/v1/events/${activeInviteEvent}/audience`, 'PUT', {selections:audienceSelections.map(({audience_type,selection_id})=>({audience_type,selection_id})),include_member_ids:[],exclude_member_ids:audienceExcludes.map(m=>m.id)}); showMessage('Audience settings saved.'); await loadAudienceState(); } catch (error) { showMessage(error.message,true); } });
        const loadAudienceState = async () => { const result = await request(`/api/v1/events/${activeInviteEvent}/audience`); audienceSelections = (result.data.selections || []).map(s => ({audience_type:s.audience_type,selection_id:s.selection_id,label:null})); audienceIncludes = []; audienceExcludes = (result.data.excludes || []).map(x => ({id:x.member_id,name:x.member?.user?.name || `Member ${x.member_id}`})); renderAudienceSelections(); renderOverrides(); document.getElementById('audience-count').textContent = `${result.data.eligible_count} eligible member(s).`; };
        const invitationFormElement = document.getElementById('individual-invite-form');
        const invitationSubmitButton = document.getElementById('send-individual-invitation');
        const invitationSubmitSpinner = document.getElementById('invite-submit-spinner');
        const invitationSubmitLabel = document.getElementById('invite-submit-label');
        const recentInviteePanel = document.getElementById('recent-invitee-confirmation');
        const recentInviteeDetails = document.getElementById('recent-invitee-details');
        const showRecentInvitee = participant => {
            const member = participant.member || null;
            const name = member?.user?.name || participant.name || 'Invitee';
            const email = member?.user?.email || participant.email || '';
            const phone = member?.user?.phone || participant.phone || '';
            const kind = participant.participant_type === 'member' ? 'Organization member' : 'External guest';
            const classification = participant.invitee_type?.name || participant.invitee_type?.label || '—';
            recentInviteeDetails.innerHTML = `<div class="font-semibold">${escapeHtml(name)}</div><div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-green-800"><span>${escapeHtml(kind)}</span><span>Classification: ${escapeHtml(classification)}</span>${email ? `<span>${escapeHtml(email)}</span>` : ''}${phone ? `<span>${escapeHtml(phone)}</span>` : ''}<span>Status: ${escapeHtml(participant.status || 'invited')}</span></div>`;
            recentInviteePanel.classList.remove('hidden');
        };
        document.getElementById('dismiss-recent-invitee')?.addEventListener('click', () => recentInviteePanel.classList.add('hidden'));
        invitationFormElement.addEventListener('submit', async event => {
            event.preventDefault();
            const invitationForm = event.currentTarget;
            const form = new FormData(invitationForm);
            const data = Object.fromEntries(form.entries());
            data.invitee_type_id = Number(data.invitee_type_id);
            if (data.participant_type === 'member') {
                data.member_id = Number(document.getElementById('selected-member-id').value);
                delete data.name;
                delete data.email;
                delete data.phone;
                delete data.company;
                delete data.designation;
                delete data.capacity;
                delete data.unit_id;
                if (!data.member_id) { showMessage('Select a member first.', true); return; }
            } else {
                delete data.member_id;
            }
            invitationSubmitButton.disabled = true;
            invitationSubmitButton.setAttribute('aria-busy', 'true');
            invitationSubmitSpinner.classList.remove('hidden');
            invitationSubmitLabel.textContent = 'Adding…';
            recentInviteePanel.classList.add('hidden');
            try {
                const response = await request(`/api/v1/events/${activeInviteEvent}/participants`, 'POST', data);
                const participant = response.data || response;
                showRecentInvitee(participant);
                showMessage('Invitee added successfully. No email has been sent.');
                await loadParticipants();
                invitationForm.reset();
                document.getElementById('selected-member-id').value = '';
                document.getElementById('selected-member-details').classList.add('hidden');
                ['selected-member-name','selected-member-number','selected-member-email','selected-member-phone','selected-member-unit'].forEach(id => { document.getElementById(id).textContent = '—'; });
                document.dispatchEvent(new CustomEvent('member-search:reset', {detail: {pickerId: 'event-invite-member-search'}}));
                await loadInviteeTypes();
                document.getElementById('participant-kind').dispatchEvent(new Event('change'));
            } catch (error) {
                showMessage(error.message, true);
            } finally {
                invitationSubmitButton.disabled = false;
                invitationSubmitButton.removeAttribute('aria-busy');
                invitationSubmitSpinner.classList.add('hidden');
                invitationSubmitLabel.textContent = 'Add Invitee';
            }
        });
        const customTypeForm = document.getElementById('custom-type-form');
        const customTypeModal = document.getElementById('custom-type-modal');
        const closeCustomTypeModal = () => {
            if (!customTypeModal) return;
            customTypeModal.classList.add('hidden');
            customTypeModal.classList.remove('flex');
        };
        document.getElementById('open-custom-type-modal')?.addEventListener('click', () => {
            customTypeModal.classList.remove('hidden');
            customTypeModal.classList.add('flex');
            customTypeModal.querySelector('input[name="name"]')?.focus();
        });
        ['close-custom-type-modal','cancel-custom-type-modal'].forEach(id => document.getElementById(id)?.addEventListener('click', closeCustomTypeModal));
        customTypeModal?.addEventListener('click', event => { if (event.target === customTypeModal) closeCustomTypeModal(); });
        document.addEventListener('keydown', event => { if (event.key === 'Escape') closeCustomTypeModal(); });
        if (customTypeForm) customTypeForm.addEventListener('submit', async event => {
            event.preventDefault();
            const customTypeFormElement = event.currentTarget;
            const form = new FormData(customTypeFormElement);
            const submit = document.getElementById('custom-type-submit');
            const feedback = document.getElementById('custom-type-feedback');
            submit.disabled = true;
            submit.textContent = 'Adding…';
            feedback.classList.add('hidden');
            try {
                const response = await request('/api/v1/events/invitee-types', 'POST', {name: String(form.get('name') || '').trim()});
                await loadInviteeTypes(document.getElementById('participant-kind').value === 'guest' ? response.data?.id : null);
                customTypeFormElement.reset();
                closeCustomTypeModal();
                showMessage(`Classification “${response.data.name}” added successfully.`);
            } catch (error) {
                feedback.textContent = error.message || 'Unable to create invitee classification.';
                feedback.className = 'text-xs text-red-700';
                showMessage(error.message, true);
            } finally {
                submit.disabled = false;
                submit.textContent = 'Add classification';
            }
        });
        let participantsPage = 1;
        let participantsLastPage = 1;
        const loadParticipants = async (page = 1) => {
            const result = await request(`/api/v1/events/${activeInviteEvent}/participants?per_page=15&page=${page}`);
            const rows = document.getElementById('participant-rows');
            const data = Array.isArray(result.data) ? result.data : (result.data?.data || []);
            participantsPage = Number(result.current_page || page);
            participantsLastPage = Number(result.last_page || 1);
            const pagination = document.getElementById('participant-pagination');
            pagination.innerHTML = `<span>Page ${participantsPage} of ${participantsLastPage} · ${result.total ?? data.length} invitees</span><div class="flex gap-2"><button type="button" id="participants-prev" class="rounded border px-3 py-1.5" ${participantsPage <= 1 ? 'disabled' : ''}>Previous</button><button type="button" id="participants-next" class="rounded border px-3 py-1.5" ${participantsPage >= participantsLastPage ? 'disabled' : ''}>Next</button></div>`;
            pagination.querySelector('#participants-prev')?.addEventListener('click', () => loadParticipants(participantsPage - 1));
            pagination.querySelector('#participants-next')?.addEventListener('click', () => loadParticipants(participantsPage + 1));
            rows.innerHTML = data.length ? data.map(p => {
                const delivery = p.pass?.notification_delivery_status || 'not_sent';
                const deliveryLabel = ({not_sent:'Not sent',not_requested:'Not sent',queued:'Queued',sending:'Sending',sent:'Sent',failed:'Failed',cancelled:'Cancelled'})[delivery] || delivery;
                const canEmail = !['cancelled','declined','attended'].includes(p.status) && !['queued','sending'].includes(delivery);
                const sendLabel = delivery === 'sent' ? 'Resend Invitation' : (delivery === 'failed' ? 'Retry Email' : 'Send Invitation');
                return `<tr>
                    <td class="px-3 py-3"><input type="checkbox" class="invitee-select" value="${p.id}" aria-label="Select invitee"></td>
                    <td class="px-3 py-3">${escapeHtml(p.member?.user?.name || p.name || p.email || 'Member')}<div class="text-xs text-gray-500">${escapeHtml(p.member?.user?.email || p.email || '')}</div></td>
                    <td class="px-3 py-3">${escapeHtml(p.participant_type)}</td>
                    <td class="px-3 py-3">${escapeHtml(p.invitee_type?.name || '-')}</td>
                    <td class="px-3 py-3">${escapeHtml(p.status)}</td>
                    <td class="px-3 py-3"><span class="${delivery === 'sent' ? 'text-green-700' : (delivery === 'failed' ? 'text-red-700' : 'text-gray-600')}">${escapeHtml(deliveryLabel)}</span></td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">
                        ${canEmail ? `<button type="button" class="send-participant-invitation rounded-md bg-sky-700 px-2 py-1 text-xs font-semibold text-white" data-id="${p.id}">${sendLabel}</button>` : (['queued','sending'].includes(delivery) ? `<span class="text-xs text-gray-500">${escapeHtml(deliveryLabel)}</span>` : '')}
                        ${p.pass && p.pass.status === 'active' ? `<button type="button" class="view-event-pass ml-1 rounded-md border border-sky-200 px-2 py-1 text-xs text-sky-700" data-pass="${p.pass.id}">View pass</button>` : ''}
                        ${p.pass && p.pass.capacity > 1 ? `<button type="button" class="add-group-attendee ml-1 rounded-md border px-2 py-1 text-xs" data-pass="${p.pass.id}">Add group attendee</button>` : ''}
                        ${!['cancelled','declined','attended'].includes(p.status) ? `<button type="button" class="cancel-participant ml-1 rounded-md border border-red-200 px-2 py-1 text-xs text-red-700" data-id="${p.id}">Cancel</button>` : ''}
                    </td>
                </tr>`;
            }).join('') : '<tr><td colspan="7" class="px-3 py-5 text-center text-gray-500">No invitees found.</td></tr>';

            const selectAll = document.getElementById('select-all-invitees');
            if (selectAll) { selectAll.checked = false; selectAll.indeterminate = false; }
            updateSelectedInviteeCount();
            rows.querySelectorAll('.invitee-select').forEach(input => input.addEventListener('change', updateSelectedInviteeCount));

            rows.querySelectorAll('.view-event-pass').forEach(button => button.addEventListener('click', () => {
                window.open(`/api/v1/events/${activeInviteEvent}/passes/${button.dataset.pass}/print`, '_blank');
            }));
            rows.querySelectorAll('.send-participant-invitation').forEach(button => button.addEventListener('click', async () => {
                button.disabled = true;
                const original = button.textContent;
                button.textContent = 'Queuing…';
                try {
                    await request(`/api/v1/events/${activeInviteEvent}/participants/${button.dataset.id}/send-invitation`, 'POST', {});
                    showMessage('Invitation email queued.');
                    await loadParticipants(participantsPage);
                } catch (error) {
                    showMessage(error.message, true);
                    button.disabled = false;
                    button.textContent = original;
                }
            }));
            rows.querySelectorAll('.cancel-participant').forEach(button => button.addEventListener('click', async () => {
                if (!confirm('Cancel this invitation?')) return;
                try {
                    await request(`/api/v1/events/${activeInviteEvent}/participants/${button.dataset.id}/cancel`, 'POST', {});
                    await loadParticipants();
                } catch (error) {
                    showMessage(error.message, true);
                }
            }));
            rows.querySelectorAll('.add-group-attendee').forEach(button => button.addEventListener('click', async () => {
                const name = prompt('Group attendee name');
                if (!name) return;
                const email = prompt('Group attendee email (optional)') || null;
                try {
                    await request(`/api/v1/events/${activeInviteEvent}/passes/${button.dataset.pass}/attendees`, 'POST', {name, email});
                    showMessage('Group attendee added to the pass.');
                } catch (error) {
                    showMessage(error.message, true);
                }
            }));
        };
        const selectedInviteeIds = () => [...document.querySelectorAll('#participant-rows .invitee-select:checked')].map(input => Number(input.value));
        const updateSelectedInviteeCount = () => {
            const count = selectedInviteeIds().length;
            const countLabel = document.getElementById('selected-invitee-count');
            const sendButton = document.getElementById('send-bulk-invitations');
            if (countLabel) countLabel.textContent = String(count);
            if (sendButton) sendButton.disabled = count === 0;
        };
        document.getElementById('select-all-invitees')?.addEventListener('change', event => {
            document.querySelectorAll('#participant-rows .invitee-select').forEach(input => { input.checked = event.target.checked; });
            updateSelectedInviteeCount();
        });
        document.getElementById('send-bulk-invitations')?.addEventListener('click', async event => {
            const ids = selectedInviteeIds();
            if (!ids.length) return;
            if (!confirm(`Send individual invitation emails to ${ids.length} selected invitee(s)? Each person will receive their own event pass link.`)) return;
            const button = event.currentTarget;
            button.disabled = true;
            const original = button.innerHTML;
            button.textContent = 'Queuing emails…';
            try {
                const result = await request(`/api/v1/events/${activeInviteEvent}/participants/send-invitations`, 'POST', {participant_ids: ids});
                showMessage(`${result.data.queued} invitation email(s) queued; ${result.data.failed} failed; ${result.data.suppressed || 0} suppressed by email policy. Each email has an individual pass link.`);
                await loadParticipants(participantsPage);
            } catch (error) {
                showMessage(error.message, true);
            } finally {
                button.innerHTML = original;
                updateSelectedInviteeCount();
            }
        });
        document.getElementById('refresh-participants').addEventListener('click', () => loadParticipants().catch(error => showMessage(error.message,true)));
        document.querySelectorAll('.invite-tab').forEach(button => button.addEventListener('click', async () => {
            document.querySelectorAll('[id^="invite-tab-"]').forEach(el => el.classList.add('hidden'));
            document.getElementById(`invite-tab-${button.dataset.tab}`).classList.remove('hidden');
            document.querySelectorAll('.invite-tab').forEach(tab => {
                const active = tab === button;
                tab.className = active ? 'invite-tab rounded-md bg-sky-700 px-3 py-2 text-sm font-medium text-white' : 'invite-tab rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700';
                tab.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            if (button.dataset.tab === 'participants') await loadParticipants();
            if (button.dataset.tab === 'audience') await loadAudienceState();
        }));
        document.querySelectorAll('.event-invite').forEach(button => button.addEventListener('click', async () => {
            if (!detailMode) {
                window.location.href = `/organization/events/${button.dataset.event}?tab=invitees`;
                return;
            }
            activeInviteEvent = button.dataset.event; activeInviteScope = button.dataset.scope || 'central'; activeInviteUnit = button.dataset.unit || null;
            document.getElementById('invite-event-id').value = activeInviteEvent;
            const panel = document.getElementById('invite-panel'); panel.setAttribute('aria-busy', 'true');
            document.getElementById('invite-tab-individual').insertAdjacentHTML('afterbegin', '<p id="invite-loading" class="mb-3 text-sm text-gray-500" role="status"><span class="inline-block mr-2 h-4 w-4 animate-spin rounded-full border-2 border-gray-300 border-t-indigo-600 align-middle"></span>Loading invitation options…</p>');
            showPanel('invite-panel');
            try { await Promise.all([loadInviteeTypes(),loadAudienceOptions()]); fillAudienceSelection(); document.querySelector('.invite-tab[data-tab="individual"]').click(); }
            catch (error) { showMessage(error.message,true); }
            finally { panel.setAttribute('aria-busy', 'false'); document.getElementById('invite-loading')?.remove(); }
        }));
        let volunteersPage = 1;
        let volunteersLastPage = 1;
        const loadVolunteers = async (page = 1) => {
            const eventId = document.getElementById('volunteer-event-id').value;
            const result = await request(`/api/v1/events/${eventId}/volunteers?per_page=15&page=${page}`);
            const active = (result.data || []).filter(v => v.status === 'active');
            volunteersPage = Number(result.current_page || page);
            volunteersLastPage = Number(result.last_page || 1);
            const list = document.getElementById('volunteer-list');
            list.innerHTML = active.length ? active.map(v => `<div class="flex items-center justify-between gap-3 px-3 py-3"><div><div class="text-sm font-medium text-gray-900">${escapeHtml(v.user?.name || 'Member')}</div><div class="text-xs text-gray-500">${escapeHtml(v.user?.email || '')}</div></div><button type="button" class="revoke-volunteer rounded-md border border-red-200 px-2.5 py-1.5 text-xs text-red-700" data-user="${v.user_id}">Revoke</button></div>`).join('') : '<p class="px-3 py-5 text-sm text-gray-500">No active volunteers assigned.</p>';
            const pagination = document.getElementById('volunteer-pagination');
            pagination.innerHTML = `<span>Page ${volunteersPage} of ${volunteersLastPage} · ${result.total ?? active.length} assignments</span><div class="flex gap-2"><button type="button" id="volunteers-prev" class="rounded border px-3 py-1.5" ${volunteersPage <= 1 ? 'disabled' : ''}>Previous</button><button type="button" id="volunteers-next" class="rounded border px-3 py-1.5" ${volunteersPage >= volunteersLastPage ? 'disabled' : ''}>Next</button></div>`;
            pagination.querySelector('#volunteers-prev')?.addEventListener('click', () => loadVolunteers(volunteersPage - 1));
            pagination.querySelector('#volunteers-next')?.addEventListener('click', () => loadVolunteers(volunteersPage + 1));
            list.querySelectorAll('.revoke-volunteer').forEach(b => b.addEventListener('click', async () => { if (!confirm('Revoke this volunteer assignment?')) return; try { await request(`/api/v1/events/${eventId}/volunteers/${b.dataset.user}`,'DELETE'); await loadVolunteers(1); } catch (error) { showMessage(error.message,true); } }));
        };
        document.getElementById('refresh-volunteers').addEventListener('click', () => loadVolunteers().catch(error => showMessage(error.message,true)));
        document.querySelectorAll('.event-volunteers').forEach(button => button.addEventListener('click', async () => {
            if (!detailMode) {
                window.location.href = `/organization/events/${button.dataset.event}?tab=volunteers`;
                return;
            }
            document.getElementById('volunteer-event-id').value = button.dataset.event;
            const panel = document.getElementById('volunteer-panel'); const list = document.getElementById('volunteer-list');
            list.innerHTML = '<p class="px-3 py-5 text-sm text-gray-500" role="status"><span class="inline-block mr-2 h-4 w-4 animate-spin rounded-full border-2 border-gray-300 border-t-indigo-600 align-middle"></span>Loading volunteers…</p>';
            panel.setAttribute('aria-busy', 'true'); showPanel('volunteer-panel');
            try { await loadVolunteers(); } catch (error) { showMessage(error.message,true); list.innerHTML = '<p class="px-3 py-5 text-sm text-red-600">Unable to load volunteers. Please try again.</p>'; }
            finally { panel.setAttribute('aria-busy', 'false'); }
        }));

        if (detailMode && detailEventId) {
            const workspaceTabs = [...document.querySelectorAll('.workspace-tab')];
            const activateWorkspaceTab = tab => {
                workspaceTabs.forEach(item => {
                    const active = item.dataset.workspaceTab === tab;
                    item.classList.toggle('is-active', active);
                    if (active) {
                        item.setAttribute('aria-current', 'page');
                    } else {
                        item.removeAttribute('aria-current');
                    }
                });

                if (tab === 'attendance') {
                    activeDetailsEvent = detailEventId;
                    openAttendanceManagement();
                    return;
                }
                if (tab === 'overview') {
                    showPanel('event-overview-panel');
                    loadEventOverview();
                    return;
                }
                if (tab === 'reports') {
                    showPanel('event-reports-panel');
                    loadEventReport();
                    return;
                }
                const selectors = {
                    details: '.event-details',
                    invitees: '.event-invite',
                    volunteers: '.event-volunteers',
                };
                const selector = selectors[tab];
                if (selector) {
                    document.querySelector(`${selector}[data-event="${detailEventId}"]`)?.click();
                }
            };
            workspaceTabs.forEach(tab => tab.addEventListener('click', () => activateWorkspaceTab(tab.dataset.workspaceTab)));
            const initialTab = workspaceTabs.some(tab => tab.dataset.workspaceTab === requestedWorkspaceTab) ? requestedWorkspaceTab : 'overview';
            activateWorkspaceTab(initialTab);
        }

    })();
    </script>
@endcomponent
