<div class="committee-page" x-on:member-search:selected="if ($event.detail.pickerId === 'committee-member-search') $wire.selectMember($event.detail.member.id)" x-on:member-search:cleared="if ($event.detail.pickerId === 'committee-member-search') $wire.clearSelectedMember()">
    <header class="committee-page-header committee-page-header-row">
        <div><h1>Manage committee members</h1><p class="committee-page-description">{{ $term->committee->name }} · {{ $term->start_date?->format('d M Y') }} – {{ $term->end_date?->format('d M Y') }}</p><p class="committee-page-description">Scope: {{ $term->committee->unit?->name ?? 'Central organization' }}</p></div>
        <div class="committee-page-actions"><a href="{{ route('committee.terms', $term->committee_id) }}" class="committee-button committee-button-secondary">← Back to terms</a></div>
    </header>
    @if (session()->has('committee_message'))<div class="committee-alert committee-alert-success">{{ session('committee_message') }}</div>@endif
    @if (session()->has('committee_error'))<div class="committee-alert committee-alert-error">{{ session('committee_error') }}</div>@endif
    @if($term->status?->value === 'active' && $canManageMemberships)
        <section class="committee-form-card">
            <h2>Add member</h2>
            @if($designationOptions->isEmpty())<p class="committee-muted">No active designations match this committee's scope. Create an appropriate designation first.</p>@else
            <form wire:submit="addCommitteeMember" class="committee-member-assignment-form">
                <div class="committee-form-field committee-assignment-designation"><label for="committee-member-designation">Designation</label><select id="committee-member-designation" wire:model="designationId" class="committee-select" required><option value="">Select a designation</option>@foreach($designationOptions as $designation)<option value="{{ $designation->id }}">{{ $designation->name }}</option>@endforeach</select>@error('designationId')<small class="committee-field-error">{{ $message }}</small>@enderror</div>
                <div class="committee-form-field committee-assignment-member">
                    @include('member::components.member-search-picker', [
                        'id' => 'committee-member-search',
                        'endpoint' => route('committee.members.search'),
                        'label' => 'Find member by name, email, or membership number',
                        'placeholder' => 'Start typing a name, email, phone, or membership number…',
                    ])
                    <small class="committee-muted">Search results appear as you type. Select one member to assign.</small>
                    @error('memberId')<small class="committee-field-error">{{ $message }}</small>@enderror
                </div>
                <div class="committee-assignment-submit"><button type="submit" class="committee-button committee-button-primary" @disabled($memberId === '' || $designationId === '')>Add</button></div>
            </form>@endif
        </section>
    @elseif($term->status?->value !== 'active')
        <div class="committee-alert">This term is not active. Member assignments are read-only until the term is active.</div>
    @endif
    @if($concludingMembershipId)<section class="committee-form-card"><h2>Conclude committee assignment</h2><p class="committee-muted">This assignment will move out of the current members list and remain available in membership history. Please record the reason.</p><form wire:submit="concludeCommitteeMember" class="committee-member-assignment-form"><div class="committee-form-field"><label for="conclusion-date">Effective date</label><input id="conclusion-date" type="date" wire:model="conclusionDate" class="committee-input" required>@error('conclusionDate')<small class="committee-field-error">{{ $message }}</small>@enderror</div><div class="committee-form-field" style="grid-column:span 2"><label for="conclusion-reason">Reason for concluding assignment</label><textarea id="conclusion-reason" wire:model="conclusionReason" rows="3" maxlength="5000" class="committee-textarea" placeholder="Enter why this committee assignment is being concluded…" required></textarea>@error('conclusionReason')<small class="committee-field-error">{{ $message }}</small>@enderror</div><div class="committee-assignment-submit"><button type="submit" class="committee-button committee-button-primary">Confirm conclusion</button> <button type="button" wire:click="cancelConclusion" class="committee-button committee-button-secondary">Cancel</button></div></form></section>@endif
    <section class="committee-table-card"><div class="committee-table-card-header"><h2>Current members</h2><a class="committee-button committee-button-secondary" href="{{ route('committee.membership-history', $term->id) }}">Membership history ({{ $formerMembershipCount }})</a></div><div class="committee-table-scroll"><table class="committee-table committee-members-table"><thead><tr><th>Photo</th><th>Order</th><th>Designation</th><th>Name</th><th>Membership number</th><th>Assigned unit</th><th>Actions</th></tr></thead><tbody>
        @forelse($term->memberships->sortBy('id') as $membership)
            @php($status = $membership->status?->value ?? (string) $membership->status)
            @php($memberRecord = $membership->member)
            @php($memberName = trim((string) $memberRecord?->user?->name) ?: 'Unnamed member')
            <tr wire:key="committee-membership-{{ $membership->id }}"><td><img src="{{ route('committee.member-photo', $memberRecord?->id ?? 0) }}" alt="Profile photo of {{ $memberName }}" class="committee-member-avatar committee-member-table-avatar" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span class="committee-member-avatar committee-member-avatar-placeholder committee-member-table-avatar" hidden>{{ mb_substr($memberName, 0, 1) }}</span></td><td>{{ $membership->designation?->sort_order ?? 100 }}</td><td>{{ $membership->designation?->name ?? '—' }} @if($membership->designation?->is_key_position)<span class="committee-status is-key-position">Key position</span>@endif</td><td class="committee-primary-cell"><a href="{{ route('committee.member-profile', $memberRecord?->id ?? 0) }}">{{ $memberName }}</a></td><td>{{ $memberRecord?->display_membership_number ?: ('Member #' . $membership->member_id) }}</td><td>{{ $memberRecord?->unit?->name ?? '—' }}</td><td>@if($canManageMemberships && $status === 'active')<button type="button" wire:click="beginConclusion({{ $membership->id }})" class="committee-button committee-button-secondary">Conclude assignment</button>@else<span class="committee-muted">—</span>@endif</td></tr>
        @empty<tr><td colspan="7" class="committee-empty-state">No current members are assigned to this term.</td></tr>@endforelse
    </tbody></table></div></section>
</div>

