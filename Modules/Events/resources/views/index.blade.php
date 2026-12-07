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
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <a href="{{ route('events.management') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">&larr; Back to events</a>
                        <h2 class="mt-2 text-xl font-bold text-gray-900">{{ $selectedEvent->title }}</h2>
                        <p class="mt-1 text-sm text-gray-500">Manage this event's details, invitees and volunteers.</p>
                    </div>
                </div>
                <nav class="mt-5 flex flex-wrap gap-2 border-b border-gray-200 pb-3" aria-label="Event management sections">
                    <button type="button" class="workspace-tab rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white" data-workspace-tab="details">Event details</button>
                    @if($selectedEvent->status->value === 'published' && $selectedEvent->visibility->value === 'restricted' && ($canInviteOrganization || ($selectedEvent->scope->value === 'unit' && in_array((int) $selectedEvent->unit_id, $inviteableUnitIds, true))))
                        <button type="button" class="workspace-tab rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700" data-workspace-tab="invitees">Invitees</button>
                    @endif
                    @if($selectedEvent->status->value === 'published' && ($canManageVolunteersOrganization || ($selectedEvent->scope->value === 'unit' && in_array((int) $selectedEvent->unit_id, $volunteerableUnitIds, true))))
                        <button type="button" class="workspace-tab rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700" data-workspace-tab="volunteers">Volunteers</button>
                    @endif
                </nav>
            </div>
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
                                    <button type="button" class="event-details rounded-md border border-gray-300 px-2.5 py-1.5 text-xs text-gray-700" data-event="{{ $event->id }}" data-title="{{ $event->title }}" data-category="{{ $event->category?->name ?? 'Uncategorized' }}" data-start="{{ $event->starts_at?->timezone($event->timezone ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}" data-end="{{ $event->ends_at?->timezone($event->timezone ?? 'Asia/Kolkata')->format('d M Y, h:i A') }}" data-scope="{{ $event->scope->value === 'unit' ? ($event->unit?->name ?? 'Unit') : 'Central' }}" data-status="{{ $event->status->value }}" data-report="{{ ($canViewReports || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $reportableUnitIds, true))) ? '1' : '0' }}" data-cancel="{{ ($event->status->value === 'published' && ($canPublishOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $publishableUnitIds, true)))) ? '1' : '0' }}" data-attendance-audit="{{ ($canAuditAttendanceOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $auditableUnitIds, true))) ? '1' : '0' }}" data-attendance-correct="{{ ($canCorrectAttendanceOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $correctableUnitIds, true))) ? '1' : '0' }}" data-no-show="{{ ($canManageNoShowsOrganization || ($event->scope->value === 'unit' && in_array((int) $event->unit_id, $noShowManageableUnitIds, true))) ? '1' : '0' }}" data-event-ended="{{ $event->ends_at?->isPast() ? '1' : '0' }}">Details</button>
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

        <section id="scan-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between"><h2 class="font-semibold text-gray-900">Attendance scan</h2><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <form id="scan-form" class="flex flex-wrap items-end gap-3"><label class="min-w-0 flex-1 text-sm font-medium text-gray-700">Pass QR token<input name="token" required autocomplete="off" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label><label class="text-sm font-medium text-gray-700">Action<select name="action" class="mt-1 block rounded-lg border-gray-300"><option value="entry">Entry</option><option value="exit">Exit</option></select></label><label class="w-28 text-sm font-medium text-gray-700">Quantity<input name="quantity" type="number" min="1" value="1" class="mt-1 block w-full rounded-lg border-gray-300 font-normal"></label><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Record scan</button></form>
        </section>

        <section id="invite-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><h2 class="font-semibold text-gray-900">Invitees and audience</h2><p class="mt-1 text-sm text-gray-500">Manage individual invitations, audience groups and invitee classifications.</p></div><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <input type="hidden" id="invite-event-id">
            <div class="mb-5 flex flex-wrap gap-2 border-b border-gray-200 pb-3"><button type="button" class="invite-tab rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white" data-tab="individual">Individual invite</button><button type="button" class="invite-tab rounded-md border px-3 py-2 text-sm font-medium" data-tab="audience">Audience groups</button><button type="button" class="invite-tab rounded-md border px-3 py-2 text-sm font-medium" data-tab="participants">Invitees list</button></div>
            <div id="invite-tab-individual" class="space-y-4">
                <form id="individual-invite-form" class="grid gap-4 md:grid-cols-2">
                    <label class="text-sm font-medium text-gray-700">Invitee kind<select name="participant_type" id="participant-kind" class="mt-1 block w-full rounded-lg border-gray-300"><option value="member">Organization member</option><option value="guest">External guest</option></select></label>
                    <label class="text-sm font-medium text-gray-700">Invitee classification<select name="invitee_type_id" id="invitee-type" required class="mt-1 block w-full rounded-lg border-gray-300"></select></label>
                    <div id="member-invite-fields" class="md:col-span-2">
                        @include('member::components.member-search-picker', ['id' => 'event-invite-member-search', 'endpoint' => '/api/v1/events/members/search', 'label' => 'Search members', 'placeholder' => 'Name, email, phone or membership number'])
                        <input type="hidden" name="member_id" id="selected-member-id">
                        <div id="selected-member-details" class="mt-3 hidden rounded-lg border border-indigo-100 bg-indigo-50/50 p-3">
                            <div class="mb-2 flex items-center justify-between gap-2"><p class="text-sm font-semibold text-gray-900">Selected organization member</p><span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">Existing member</span></div>
                            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                                <div><dt class="text-xs font-medium text-gray-500">Name</dt><dd id="selected-member-name" class="mt-0.5 font-medium text-gray-900">—</dd></div>
                                <div><dt class="text-xs font-medium text-gray-500">Membership number</dt><dd id="selected-member-number" class="mt-0.5 text-gray-900">—</dd></div>
                                <div><dt class="text-xs font-medium text-gray-500">Email</dt><dd id="selected-member-email" class="mt-0.5 break-all text-gray-900">—</dd></div>
                                <div><dt class="text-xs font-medium text-gray-500">Phone</dt><dd id="selected-member-phone" class="mt-0.5 text-gray-900">—</dd></div>
                                <div><dt class="text-xs font-medium text-gray-500">Unit</dt><dd id="selected-member-unit" class="mt-0.5 text-gray-900">—</dd></div>
                            </dl>
                            <p class="mt-2 text-xs text-gray-500">Member details are retrieved from the Member module and cannot be edited here.</p>
                        </div>
                    </div>
                    <div id="guest-invite-fields" class="hidden md:col-span-2">
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="text-sm font-medium text-gray-700">Name<input name="name" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Email<input name="email" type="email" maxlength="254" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Phone<input name="phone" maxlength="40" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Company<input name="company" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Designation<input name="designation" maxlength="200" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label class="text-sm font-medium text-gray-700">Pass capacity / group size<input name="capacity" type="number" min="1" max="1000" value="1" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                            <label id="guest-unit-field" class="hidden text-sm font-medium text-gray-700">Unit for Unit Guest<select name="unit_id" id="guest-unit" class="mt-1 block w-full rounded-lg border-gray-300"></select></label>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 md:col-span-2"><button class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Send invitation</button><span class="text-xs text-gray-500">Pass issuance remains a separate action after invitation.</span></div>
                </form>
                @if($canManageOrganization)
                    <div class="rounded-lg border border-gray-200 p-4">
                        <h3 class="text-sm font-semibold text-gray-900">Organization-specific invitee type</h3>
                        <p class="mt-1 text-xs text-gray-500">Create classifications for external guests, such as VIP, Sponsor or Special Guest. Organization members use the system-defined Internal Member classification.</p>
                        <form id="custom-type-form" class="mt-3 flex flex-wrap gap-2">
                            <input name="name" required maxlength="100" placeholder="e.g. Special Guest" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm">
                            <button type="submit" id="custom-type-submit" class="rounded-lg border px-3 py-2 text-sm font-medium">Add type</button>
                        </form>
                        <p id="custom-type-feedback" class="mt-2 hidden text-xs" role="status" aria-live="polite"></p>
                    </div>
                @endif
            </div>
            <div id="invite-tab-audience" class="hidden space-y-4">
                <div class="grid gap-3 md:grid-cols-3"><label class="text-sm font-medium text-gray-700">Audience group<select id="audience-type" class="mt-1 block w-full rounded-lg border-gray-300"><option value="all_members">All members</option><option value="specific_unit">Specific unit</option><option value="central_committee">Central committee members</option><option value="all_unit_committees">All unit committee members</option><option value="specific_unit_committee">Specific unit committee</option><option value="all_committees">All committee members</option><option value="specific_designation">Specific designation</option></select></label><label id="audience-selection-field" class="hidden text-sm font-medium text-gray-700">Select group<select id="audience-selection-id" class="mt-1 block w-full rounded-lg border-gray-300"></select></label><div class="flex items-end"><button type="button" id="add-audience-selection" class="rounded-lg border px-3 py-2 text-sm font-medium">Add group</button></div></div>
                <div><h3 class="text-sm font-semibold text-gray-900">Selected audience groups</h3><ul id="audience-selection-list" class="mt-2 space-y-1 text-sm text-gray-600"><li>No groups selected.</li></ul></div>
                <div class="grid gap-4 md:grid-cols-2"><div id="audience-member-search-wrap">
                        @include('member::components.member-search-picker', ['id' => 'event-audience-member-search', 'endpoint' => '/api/v1/events/members/search', 'label' => 'Find member to include or exclude', 'placeholder' => 'Search members'])
                    </div><div><h3 class="text-sm font-semibold text-gray-900">Individual overrides</h3><ul id="override-list" class="mt-2 space-y-1 text-sm text-gray-600"><li>No individual overrides.</li></ul></div></div>
                <div class="flex flex-wrap gap-2"><button type="button" id="save-audience" class="rounded-lg border px-4 py-2 text-sm font-semibold">Save audience</button><button type="button" id="invite-audience" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Invite eligible members</button></div>
                <p id="audience-count" class="text-sm text-gray-500"></p>
            </div>
            <div id="invite-tab-participants" class="hidden"><div class="mb-3 flex items-center justify-between"><h3 class="font-semibold text-gray-900">Event invitees</h3><button type="button" id="refresh-participants" class="rounded-md border px-3 py-1.5 text-sm">Refresh</button></div><div class="overflow-x-auto"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Invitee</th><th class="px-3 py-2">Kind</th><th class="px-3 py-2">Classification</th><th class="px-3 py-2">Status</th><th class="px-3 py-2 text-right">Actions</th></tr></thead><tbody id="participant-rows" class="divide-y divide-gray-100"><tr><td colspan="5" class="px-3 py-5 text-center text-gray-500">Loading invitees…</td></tr></tbody></table></div><div id="participant-pagination" class="mt-3 flex items-center justify-between gap-3 text-sm text-gray-600"></div></div>
        </section>
        <section id="volunteer-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between"><div><h2 class="font-semibold text-gray-900">Event volunteers</h2><p class="mt-1 text-sm text-gray-500">Assign or revoke active organization members.</p></div><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <input type="hidden" id="volunteer-event-id"><div id="volunteer-member-search-wrap">
                @include('member::components.member-search-picker', ['id' => 'event-volunteer-member-search', 'endpoint' => '/api/v1/events/volunteers/members/search', 'label' => 'Search member', 'placeholder' => 'Name, email, phone or membership number'])
            </div><div class="mt-5 flex items-center justify-between"><h3 class="font-semibold text-gray-900">Assignments</h3><button type="button" id="refresh-volunteers" class="rounded-md border px-3 py-1.5 text-sm">Refresh</button></div><div id="volunteer-list" class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-200"></div><div id="volunteer-pagination" class="mt-3 flex items-center justify-between gap-3 text-sm text-gray-600"></div>
        </section>
        <section id="event-details-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="mb-4 flex items-center justify-between"><h2 class="font-semibold text-gray-900">Event details</h2><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><p class="text-xs text-gray-500">Event</p><p id="details-title" class="mt-1 font-semibold text-gray-900"></p></div>
                <div><p class="text-xs text-gray-500">Category</p><p id="details-category" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Starts</p><p id="details-start" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Ends</p><p id="details-end" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Scope</p><p id="details-scope" class="mt-1 text-sm text-gray-800"></p></div>
                <div><p class="text-xs text-gray-500">Status</p><p id="details-status" class="mt-1 text-sm text-gray-800"></p></div>
            </div>
            <div class="mt-5 flex flex-wrap gap-2">
                <button type="button" id="details-edit" class="hidden rounded-md border border-indigo-200 px-3 py-2 text-sm text-indigo-700 hover:bg-indigo-50">Edit event</button>
                <button type="button" id="details-report" class="hidden rounded-md border border-gray-300 px-3 py-2 text-sm hover:bg-gray-50">View report</button>
                <button type="button" id="details-attendance" class="hidden rounded-md border border-indigo-200 px-3 py-2 text-sm text-indigo-700 hover:bg-indigo-50">Attendance management</button>
                <button type="button" id="details-cancel" class="hidden rounded-md border border-red-200 px-3 py-2 text-sm text-red-700 hover:bg-red-50">Cancel event</button>
            </div>
            <div id="details-report-content" class="mt-4 hidden max-h-96 overflow-auto rounded-lg bg-gray-50 p-4 text-xs text-gray-700"></div>
        </section>
        <section id="attendance-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm" aria-live="polite">
            <div class="mb-4 flex items-center justify-between gap-3"><div><h2 class="font-semibold text-gray-900">Attendance management</h2><p id="attendance-event-label" class="mt-1 text-sm text-gray-500"></p></div><button type="button" class="panel-close text-sm text-gray-500">Close</button></div>
            @if($canAuditAttendanceOrganization || $auditableUnitIds !== [])
            <div id="attendance-audit-section" class="mb-6">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold text-gray-900">Scan history</h3><button type="button" id="refresh-attendance-audit" class="rounded-md border px-3 py-1.5 text-sm">Refresh history</button></div>
                <form id="attendance-audit-filters" class="mb-3 grid gap-3 sm:grid-cols-4">
                    <label class="text-sm text-gray-700">Action<select name="action" class="mt-1 block w-full rounded-lg border-gray-300"><option value="">All actions</option><option value="entry">Entry</option><option value="exit">Exit</option></select></label>
                    <label class="text-sm text-gray-700">From<input name="from" type="date" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                    <label class="text-sm text-gray-700">To<input name="to" type="date" class="mt-1 block w-full rounded-lg border-gray-300"></label>
                    <label class="text-sm text-gray-700">Pass ID (optional)<input name="pass_id" type="number" min="1" class="mt-1 block w-full rounded-lg border-gray-300" placeholder="Any pass"></label>
                    <div class="sm:col-span-4"><button class="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white">Apply filters</button><button type="reset" class="ml-2 rounded-md border px-3 py-2 text-sm">Clear</button></div>
                </form>
                <div class="overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm"><thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Time</th><th class="px-3 py-2">Action</th><th class="px-3 py-2">Attendee / participant</th><th class="px-3 py-2">Pass</th><th class="px-3 py-2">Quantity</th><th class="px-3 py-2">Scanned by</th></tr></thead><tbody id="attendance-scan-rows"><tr><td colspan="6" class="px-3 py-5 text-center text-gray-500">Select an event to load attendance history.</td></tr></tbody></table></div>
                <div class="mt-3 flex items-center justify-between text-sm"><span id="attendance-scan-meta" class="text-gray-500"></span><div class="flex gap-2"><button type="button" id="attendance-scan-prev" class="rounded-md border px-3 py-1.5" disabled>Previous</button><button type="button" id="attendance-scan-next" class="rounded-md border px-3 py-1.5" disabled>Next</button></div></div>
                <div class="mt-5"><h4 class="mb-2 text-sm font-semibold text-gray-800">Manual correction history</h4><div id="attendance-correction-rows" class="divide-y divide-gray-100 rounded-lg border border-gray-200"><p class="px-3 py-4 text-sm text-gray-500">No correction history loaded.</p></div></div>
            </div>
            @endif
            @if($canCorrectAttendanceOrganization || $correctableUnitIds !== [])
            <div id="attendance-correction-section" class="mb-6 border-t border-gray-100 pt-5">
                <h3 class="mb-3 font-semibold text-gray-900">Manual attendance correction</h3>
                <p class="mb-3 text-sm text-gray-500">Corrections are recorded in the audit trail. Select a pass and provide a reason of at least 10 characters.</p>
                <form id="attendance-correction-form" class="grid gap-3 md:grid-cols-2">
                    <label class="text-sm text-gray-700 md:col-span-2">Pass<select name="pass_id" id="attendance-correction-pass" required class="mt-1 block w-full rounded-lg border-gray-300"><option value="">Loading event passes…</option></select></label>
                    <label class="text-sm text-gray-700">Correction type<select id="attendance-correction-type" class="mt-1 block w-full rounded-lg border-gray-300"><option value="quantity">Correct pass occupancy</option><option value="attendee">Correct individual attendee</option></select></label>
                    <label id="attendance-correction-quantity-field" class="text-sm text-gray-700">Correct number currently inside<input name="current_inside" type="number" min="0" required class="mt-1 block w-full rounded-lg border-gray-300"></label>
                    <label id="attendance-correction-attendee-field" class="hidden text-sm text-gray-700">Attendee<select name="attendee_id" id="attendance-correction-attendee" class="mt-1 block w-full rounded-lg border-gray-300"><option value="">Select attendee</option></select></label>
                    <label id="attendance-correction-status-field" class="hidden text-sm text-gray-700">Corrected status<select name="status" class="mt-1 block w-full rounded-lg border-gray-300"><option value="inside">Inside</option><option value="outside">Outside</option></select></label>
                    <label class="text-sm text-gray-700 md:col-span-2">Reason<textarea name="reason" required minlength="10" maxlength="1000" rows="2" class="mt-1 block w-full rounded-lg border-gray-300" placeholder="Explain why this correction is required"></textarea></label>
                    <div class="md:col-span-2"><button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">Save correction</button></div>
                </form>
            </div>
            @endif
            @if($canManageNoShowsOrganization || $noShowManageableUnitIds !== [])
            <div id="attendance-no-show-section" class="border-t border-gray-100 pt-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2"><div><h3 class="font-semibold text-gray-900">No-show management</h3><p class="mt-1 text-sm text-gray-500">Only participants without recorded attendance can be marked as no-shows, and only after the event ends.</p></div><button type="button" id="refresh-no-shows" class="rounded-md border px-3 py-1.5 text-sm">Refresh participants</button></div>
                <div id="no-show-list" class="divide-y divide-gray-100 rounded-lg border border-gray-200"><p class="px-3 py-4 text-sm text-gray-500">Select an event to load participants.</p></div>
            </div>
            @endif
        </section>
        <section id="result-panel" class="hidden rounded-xl border border-gray-200 bg-white p-5 shadow-sm"><div class="mb-3 flex items-center justify-between"><h2 id="result-title" class="font-semibold text-gray-900">Details</h2><button type="button" class="panel-close text-sm text-gray-500">Close</button></div><pre id="result-content" class="max-h-96 overflow-auto rounded-lg bg-gray-50 p-4 text-xs text-gray-700"></pre></section>
    </main>

    <style>
        .events-page button { cursor: pointer; transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease; }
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
        const requestedWorkspaceTab = @json(request()->query('tab', 'details'));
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
        const showPanel = id => { document.querySelectorAll('#create-panel,#categories-panel,#scan-panel,#result-panel,#invite-panel,#volunteer-panel,#event-details-panel,#attendance-panel').forEach(panel => panel.classList.add('hidden')); document.getElementById(id).classList.remove('hidden'); };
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

        document.getElementById('scan-form').addEventListener('submit', async event => {
            event.preventDefault(); const form = new FormData(event.currentTarget); const data = Object.fromEntries(form.entries()); data.quantity = Number(data.quantity);
            try { const result = await request('/api/v1/events/attendance/scan', 'POST', data); showMessage('Attendance recorded successfully.'); document.getElementById('result-title').textContent = 'Scan result'; document.getElementById('result-content').textContent = JSON.stringify(result.data || result, null, 2); showPanel('result-panel'); event.currentTarget.reset(); } catch (error) { showMessage(error.message, true); }
        });
        document.querySelectorAll('.event-publish').forEach(button => button.addEventListener('click', async () => { if (!confirm('Publish this event?')) return; try { await request(`/api/v1/events/${button.dataset.event}/publish`, 'POST', {}); window.location.reload(); } catch (error) { showMessage(error.message, true); } }));
        let activeDetailsEvent = null;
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
            document.getElementById('details-report-content').classList.add('hidden');
            showPanel('event-details-panel');
        }));
        document.getElementById('details-edit')?.addEventListener('click', () => {
            document.querySelector(`.event-edit[data-event="${activeDetailsEvent}"]`)?.click();
        });
        let activeAttendanceEvent = null;
        let attendancePage = 1;
        let attendanceLastPage = 1;
        let attendanceParticipants = [];
        let attendanceCanAudit = false;
        let attendanceCanCorrect = false;
        let attendanceCanNoShow = false;
        let attendanceEventEnded = false;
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
            attendanceRows.innerHTML = rows.length ? rows.map(scan => `<tr><td class="whitespace-nowrap px-3 py-2">${escapeHtml(scan.scanned_at ? new Date(scan.scanned_at).toLocaleString() : '—')}</td><td class="px-3 py-2"><span class="rounded-full px-2 py-1 text-xs ${scan.action === 'entry' ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-700'}">${escapeHtml(scan.action)}</span></td><td class="px-3 py-2">${escapeHtml(scan.attendee?.name || scan.pass?.participant?.name || '—')}<div class="text-xs text-gray-500">${escapeHtml(scan.attendee?.category || scan.pass?.participant?.participant_type || '')}</div></td><td class="px-3 py-2">${scan.pass?.id ?? '—'}</td><td class="px-3 py-2">${scan.quantity ?? 1}</td><td class="px-3 py-2">${escapeHtml(scan.scanner?.name || '—')}</td></tr>`).join('') : '<tr><td colspan="6" class="px-3 py-5 text-center text-gray-500">No attendance scans match these filters.</td></tr>';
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
        };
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
        const renderNoShowParticipants = () => {
            const list = document.getElementById('no-show-list');
            if (!list) return;
            const eligible = attendanceParticipants.filter(p => !['cancelled','declined','no_show','attended'].includes(p.status) && !(Number(p.pass?.attendance_scans_count || 0) > 0) && !(Number(p.pass?.current_inside || 0) > 0));
            list.innerHTML = eligible.length ? eligible.map(p => `<div class="flex flex-wrap items-center justify-between gap-3 px-3 py-3"><div><div class="text-sm font-medium text-gray-900">${escapeHtml(p.member?.user?.name || p.name || p.email || `Participant ${p.id}`)}</div><div class="text-xs text-gray-500">${escapeHtml(p.participant_type)} · ${escapeHtml(p.status)}${p.pass ? ` · Pass #${p.pass.id}` : ''}</div></div>${attendanceCanNoShow && attendanceEventEnded ? `<button type="button" class="mark-no-show rounded-md border border-amber-200 px-3 py-1.5 text-xs font-semibold text-amber-800" data-participant="${p.id}">Mark no-show</button>` : ''}</div>`).join('') : '<p class="px-3 py-4 text-sm text-gray-500">No eligible participants remain in this event.</p>';
            list.querySelectorAll('.mark-no-show').forEach(button => button.addEventListener('click', async () => {
                const participant = attendanceParticipants.find(p => String(p.id) === button.dataset.participant);
                const name = participant?.member?.user?.name || participant?.name || 'this participant';
                if (!confirm(`Mark ${name} as a no-show? This is allowed only after the event ends and when no attendance has been recorded.`)) return;
                button.disabled = true;
                try { await request(`/api/v1/events/${activeAttendanceEvent}/participants/${button.dataset.participant}/no-show`, 'POST', {}); showMessage('Participant marked as a no-show.'); await loadAttendanceParticipants(); }
                catch (error) { showMessage(error.message, true); button.disabled = false; }
            }));
        };
        const loadAttendanceCorrections = async () => {
            if (!attendanceCanAudit) return;
            const result = await request(`/api/v1/events/${activeAttendanceEvent}/attendance/corrections`);
            const corrections = result.data?.data || result.data || [];
            const list = document.getElementById('attendance-correction-rows');
            if (!list) return;
            list.innerHTML = corrections.length ? corrections.map(c => `<div class="px-3 py-3 text-sm"><div class="flex flex-wrap justify-between gap-2"><strong>Pass #${c.event_pass_id}${c.event_pass_attendee_id ? ` · Attendee #${c.event_pass_attendee_id}` : ''}</strong><span class="text-xs text-gray-500">${escapeHtml(c.corrected_at ? new Date(c.corrected_at).toLocaleString() : '')}</span></div><p class="mt-1 text-gray-700">${c.before_attendee_status ? `${escapeHtml(c.before_attendee_status)} → ${escapeHtml(c.after_attendee_status)}` : `${c.before_inside} → ${c.after_inside} inside`} · Δ ${c.occupancy_delta}</p><p class="mt-1 text-xs text-gray-500">${escapeHtml(c.reason)} · ${escapeHtml(c.corrector?.name || 'Authorized user')}</p></div>`).join('') : '<p class="px-3 py-4 text-sm text-gray-500">No attendance corrections recorded.</p>';
        };
        const openAttendanceManagement = async () => {
            const button = document.querySelector(`.event-details[data-event="${activeDetailsEvent}"]`);
            attendanceCanAudit = button?.dataset.attendanceAudit === '1';
            attendanceCanCorrect = button?.dataset.attendanceCorrect === '1';
            attendanceCanNoShow = button?.dataset.noShow === '1';
            attendanceEventEnded = button?.dataset.eventEnded === '1';
            activeAttendanceEvent = activeDetailsEvent;
            document.getElementById('attendance-event-label').textContent = document.getElementById('details-title').textContent;
            document.getElementById('attendance-audit-section')?.classList.toggle('hidden', !attendanceCanAudit);
            document.getElementById('attendance-correction-section')?.classList.toggle('hidden', !attendanceCanCorrect);
            document.getElementById('attendance-no-show-section')?.classList.toggle('hidden', !attendanceCanNoShow);
            showPanel('attendance-panel');
            try {
                await loadAttendanceParticipants();
                if (attendanceCanAudit) await Promise.all([loadAttendanceScans(1), loadAttendanceCorrections()]);
            } catch (error) { showMessage(error.message, true); }
        };
        const attendanceButton = document.getElementById('details-attendance');
        if (attendanceButton) attendanceButton.addEventListener('click', openAttendanceManagement);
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
            try { await request(`/api/v1/events/${activeAttendanceEvent}/passes/${passId}/attendance-corrections`, 'POST', data); showMessage('Attendance correction saved and audited.'); event.currentTarget.reset(); document.getElementById('attendance-correction-type').dispatchEvent(new Event('change')); await Promise.all([loadAttendanceParticipants(), loadAttendanceCorrections()]); }
            catch (error) { showMessage(error.message, true); }
            finally { button.disabled = false; }
        });
        document.getElementById('refresh-no-shows')?.addEventListener('click', () => loadAttendanceParticipants().catch(error => showMessage(error.message, true)));

        document.getElementById('details-report').addEventListener('click', async event => {
            const button = event.currentTarget; button.disabled = true; button.textContent = 'Loading report…';
            try { const result = await request(`/api/v1/events/${activeDetailsEvent}/report`); const output = document.getElementById('details-report-content'); output.textContent = JSON.stringify(result.data || result, null, 2); output.classList.remove('hidden'); }
            catch (error) { showMessage(error.message, true); }
            finally { button.disabled = false; button.textContent = 'View report'; }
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
        const renderOverrides = () => { const list = document.getElementById('override-list'); const rows = [...audienceIncludes.map(m => ({...m, action:'include'})), ...audienceExcludes.map(m => ({...m, action:'exclude'}))]; list.innerHTML = rows.length ? rows.map(m => `<li class="flex items-center justify-between gap-2"><span>${escapeHtml(m.name)} · ${m.action}</span><button type="button" class="remove-override text-xs text-red-600" data-id="${m.id}" data-action="${m.action}">Remove</button></li>`).join('') : '<li>No individual overrides.</li>'; list.querySelectorAll('.remove-override').forEach(b => b.addEventListener('click', () => { const target = b.dataset.action === 'include' ? audienceIncludes : audienceExcludes; const i = target.findIndex(m => String(m.id) === b.dataset.id); if (i >= 0) target.splice(i,1); renderOverrides(); })); };
        const renderAudienceSelections = () => { const list = document.getElementById('audience-selection-list'); list.innerHTML = audienceSelections.length ? audienceSelections.map((s,i) => `<li class="flex items-center justify-between gap-2"><span>${escapeHtml(audienceLabels[s.audience_type])}${s.label ? ': '+escapeHtml(s.label) : ''}</span><button type="button" class="remove-audience text-xs text-red-600" data-index="${i}">Remove</button></li>`).join('') : '<li>No groups selected.</li>'; list.querySelectorAll('.remove-audience').forEach(b => b.addEventListener('click', () => { audienceSelections.splice(Number(b.dataset.index),1); renderAudienceSelections(); })); };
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
                const action = prompt(`Add ${member.name || 'this member'} as include or exclude?`, 'include');
                if (['include', 'exclude'].includes(action)) {
                    const target = action === 'include' ? audienceIncludes : audienceExcludes;
                    const other = action === 'include' ? audienceExcludes : audienceIncludes;
                    if (other.some(item => Number(item.id) === Number(member.id))) showMessage('A member cannot be both included and excluded.', true);
                    else if (!target.some(item => Number(item.id) === Number(member.id))) target.push(member);
                    renderOverrides();
                }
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
            if (!member) {
                document.getElementById('selected-member-id').value = '';
                document.getElementById('selected-member-details').classList.add('hidden');
                document.dispatchEvent(new CustomEvent('member-search:reset', {detail: {pickerId: 'event-invite-member-search'}}));
            }
        });
        document.getElementById('audience-type').addEventListener('change', fillAudienceSelection);
        document.getElementById('add-audience-selection').addEventListener('click', () => { const type = document.getElementById('audience-type').value; const id = document.getElementById('audience-selection-id').value; const options = JSON.parse(document.getElementById('audience-type').dataset.options || '{}'); const key = type === 'specific_unit' ? 'units' : type === 'specific_unit_committee' ? 'committees' : 'designations'; const found = (options[key] || []).find(x => String(x.id) === id); if (['specific_unit','specific_unit_committee','specific_designation'].includes(type) && !found) { showMessage('Select a valid group first.', true); return; } if (!audienceSelections.some(s => s.audience_type === type && String(s.selection_id || '') === String(id || ''))) audienceSelections.push({audience_type:type, selection_id:id ? Number(id) : null, label:found?.name || null}); renderAudienceSelections(); });
        document.getElementById('save-audience').addEventListener('click', async () => { try { await request(`/api/v1/events/${activeInviteEvent}/audience`, 'PUT', {selections:audienceSelections.map(({audience_type,selection_id})=>({audience_type,selection_id})),include_member_ids:audienceIncludes.map(m=>m.id),exclude_member_ids:audienceExcludes.map(m=>m.id)}); showMessage('Audience settings saved.'); await loadAudienceState(); } catch (error) { showMessage(error.message,true); } });
        const loadAudienceState = async () => { const result = await request(`/api/v1/events/${activeInviteEvent}/audience`); audienceSelections = (result.data.selections || []).map(s => ({audience_type:s.audience_type,selection_id:s.selection_id,label:null})); audienceIncludes = (result.data.includes || []).map(x => ({id:x.member_id,name:x.member?.user?.name || `Member ${x.member_id}`})); audienceExcludes = (result.data.excludes || []).map(x => ({id:x.member_id,name:x.member?.user?.name || `Member ${x.member_id}`})); renderAudienceSelections(); renderOverrides(); document.getElementById('audience-count').textContent = `${result.data.eligible_count} eligible member(s).`; };
        document.getElementById('invite-audience').addEventListener('click', async () => { if (!confirm('Invite all eligible members? Existing invitees will be skipped.')) return; try { const result = await request(`/api/v1/events/${activeInviteEvent}/audience/invite`, 'POST', {}); showMessage(`${result.data.invited} invited with individual passes issued; ${result.data.skipped.length} skipped.`); await loadParticipants(); } catch (error) { showMessage(error.message,true); } });
        document.getElementById('individual-invite-form').addEventListener('submit', async event => {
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
                if (!data.member_id) { showMessage('Select a member first.', true); return; }
            } else {
                delete data.member_id;
            }
            try {
                await request(`/api/v1/events/${activeInviteEvent}/participants`, 'POST', data);
                showMessage(data.participant_type === 'member'
                    ? 'Invitation recorded and an individual pass was issued.'
                    : 'Invitation recorded. You can issue the guest pass from the participant list.');
                await loadParticipants();
                invitationForm.reset();
                document.getElementById('selected-member-id').value = '';
                document.getElementById('selected-member-details').classList.add('hidden');
                ['selected-member-name','selected-member-number','selected-member-email','selected-member-phone','selected-member-unit'].forEach(id => { document.getElementById(id).textContent = '—'; });
                document.dispatchEvent(new CustomEvent('member-search:reset', {detail: {pickerId: 'event-invite-member-search'}}));
                await loadInviteeTypes();
            } catch (error) {
                showMessage(error.message, true);
            }
        });
        const customTypeForm = document.getElementById('custom-type-form');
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
                feedback.textContent = `“${response.data.name}” has been added. Select External guest to use it.`;
                feedback.className = 'mt-2 text-xs text-green-700';
                showMessage('Custom invitee type created.');
            } catch (error) {
                feedback.textContent = error.message || 'Unable to create invitee type.';
                feedback.className = 'mt-2 text-xs text-red-700';
                showMessage(error.message, true);
            } finally {
                submit.disabled = false;
                submit.textContent = 'Add type';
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
            rows.innerHTML = data.length ? data.map(p => `<tr>
                <td class="px-3 py-3">${escapeHtml(p.member?.user?.name || p.name || p.email || 'Member')}</td>
                <td class="px-3 py-3">${escapeHtml(p.participant_type)}</td>
                <td class="px-3 py-3">${escapeHtml(p.invitee_type?.name || '-')}</td>
                <td class="px-3 py-3">${escapeHtml(p.status)}</td>
                <td class="px-3 py-3 text-right">
                    ${p.pass && p.pass.status === 'active'
                        ? `<button type="button" class="view-event-pass rounded-md border border-indigo-200 px-2 py-1 text-xs text-indigo-700" data-pass="${p.pass.id}">View / Print pass</button>`
                        : (!p.pass && !['cancelled','declined'].includes(p.status)
                            ? `<button type="button" class="issue-participant-pass rounded-md border px-2 py-1 text-xs" data-id="${p.id}">Issue pass</button>`
                            : `<span class="text-xs text-gray-400">${p.pass ? escapeHtml(p.pass.status) : 'No pass'}</span>`)}
                    ${p.pass && p.pass.capacity > 1 ? `<button type="button" class="add-group-attendee ml-1 rounded-md border px-2 py-1 text-xs" data-pass="${p.pass.id}">Add group attendee</button>` : ''}
                    ${!['cancelled','declined','attended'].includes(p.status) ? `<button type="button" class="cancel-participant ml-1 rounded-md border border-red-200 px-2 py-1 text-xs text-red-700" data-id="${p.id}">Cancel</button>` : ''}
                </td>
            </tr>`).join('') : '<tr><td colspan="5" class="px-3 py-5 text-center text-gray-500">No invitees found.</td></tr>';

            rows.querySelectorAll('.view-event-pass').forEach(button => button.addEventListener('click', () => {
                window.open(`/api/v1/events/${activeInviteEvent}/passes/${button.dataset.pass}/print`, '_blank');
            }));
            rows.querySelectorAll('.issue-participant-pass').forEach(button => button.addEventListener('click', async () => {
                try {
                    await request(`/api/v1/events/${activeInviteEvent}/participants/${button.dataset.id}/pass`, 'POST', {});
                    showMessage('Pass issued successfully.');
                    await loadParticipants();
                } catch (error) {
                    showMessage(error.message, true);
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
        document.getElementById('refresh-participants').addEventListener('click', () => loadParticipants().catch(error => showMessage(error.message,true)));
        document.querySelectorAll('.invite-tab').forEach(button => button.addEventListener('click', async () => { document.querySelectorAll('[id^="invite-tab-"]').forEach(el => el.classList.add('hidden')); document.getElementById(`invite-tab-${button.dataset.tab}`).classList.remove('hidden'); document.querySelectorAll('.invite-tab').forEach(b => b.className = 'invite-tab rounded-md border px-3 py-2 text-sm font-medium'); button.className = 'invite-tab rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white'; if (button.dataset.tab === 'participants') await loadParticipants(); if (button.dataset.tab === 'audience') await loadAudienceState(); }));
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
                    item.classList.toggle('bg-indigo-600', active);
                    item.classList.toggle('text-white', active);
                    item.classList.toggle('font-semibold', active);
                    item.classList.toggle('border', !active);
                    item.classList.toggle('border-gray-300', !active);
                    item.classList.toggle('text-gray-700', !active);
                });
                const selector = tab === 'details' ? '.event-details' : (tab === 'invitees' ? '.event-invite' : '.event-volunteers');
                document.querySelector(`${selector}[data-event="${detailEventId}"]`)?.click();
            };
            workspaceTabs.forEach(tab => tab.addEventListener('click', () => activateWorkspaceTab(tab.dataset.workspaceTab)));
            const initialTab = workspaceTabs.some(tab => tab.dataset.workspaceTab === requestedWorkspaceTab) ? requestedWorkspaceTab : 'details';
            activateWorkspaceTab(initialTab);
        }

    })();
    </script>
@endcomponent
