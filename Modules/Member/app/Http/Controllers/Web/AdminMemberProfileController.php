<?php

namespace Modules\Member\Http\Controllers\Web;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Member\Http\Requests\UpdateMemberProfileRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Services\AuthorizationService;
use Modules\Member\Models\AdminMemberNote;
use Modules\Member\Models\Member;
use Modules\Member\Models\MemberDependant;
use Modules\Member\Models\MemberDependantRelationship;
use Modules\Member\Models\MemberRelationship;
use Modules\Member\Models\SpouseMembershipInvitation;
use Modules\Member\Models\SpouseRelationshipRequest;
use Modules\Member\Models\Membership;
use Modules\Member\Enums\MembershipStatus;
use Modules\Member\Services\MemberProfileService;
use Modules\Member\Services\MemberDependantService;
use Modules\Member\Services\MemberDependantRelationshipService;
use Modules\Member\Models\MembershipApplication;
use Modules\Member\Models\MemberPayment;
use Modules\Member\Models\MemberPaymentItem;
use Modules\Member\Models\MemberPaymentObligation;
use Modules\Member\Enums\MemberPaymentObligationStatus;
use Modules\Member\Services\MemberPaymentService;
use Modules\Member\Models\UserIdentification;
use Modules\Member\Models\MemberUnitTransfer;
use Modules\Member\Enums\MemberUnitTransferStatus;
use Modules\Member\Services\MemberProfileSectionExtensionRegistry;
use libphonenumber\PhoneNumberUtil;

class AdminMemberProfileController extends Controller
{
    public function show(int $member, CurrentOrganization $currentOrganization, AuthorizationService $authorization, MemberPaymentService $payments)
    {

        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember($member, $currentOrganization, $authorization, 'view');

        $emergencyContacts = $memberRecord->user?->emergencyContacts ?? collect();
        $identificationDocuments = UserIdentification::query()
            ->where('user_id', $memberRecord->user_id)
            ->with(['identificationType', 'media'])
            ->orderBy('id')
            ->get();

        $organizationContext = new AuthorizationContext((int) $organization->id);
        $canEdit = $authorization->can(auth()->user(), 'members.update', $organizationContext)
            || ($unitContext !== null && $authorization->can(auth()->user(), 'members.update', $unitContext));
        // A submitted or approved transfer is still in progress. Do not offer
        // another request while one of these transfers exists for this member.
        $pendingUnitTransfer = MemberUnitTransfer::query()
            ->where('organization_id', $organization->id)
            ->where(function ($query) use ($memberRecord): void {
                $query->where('member_id', $memberRecord->id)
                    ->orWhere('spouse_member_id', $memberRecord->id);
            })
            ->whereIn('status', [
                MemberUnitTransferStatus::DRAFT->value,
                MemberUnitTransferStatus::SUBMITTED->value,
                MemberUnitTransferStatus::APPROVED->value,
                MemberUnitTransferStatus::REVIEWED->value,
            ])
            ->with(['fromUnit', 'toUnit'])
            ->latest('submitted_at')
            ->latest('id')
            ->first();

        // Keep the complete transfer audit trail for this member, including
        // transfers where they were included as the spouse rather than requester.
        $unitTransferHistory = MemberUnitTransfer::query()
            ->where('organization_id', $organization->id)
            ->where(function ($query) use ($memberRecord): void {
                $query->where('member_id', $memberRecord->id)
                    ->orWhere('spouse_member_id', $memberRecord->id);
            })
            ->with([
                'member.user:id,name',
                'spouse.user:id,name',
                'fromUnit:id,name',
                'toUnit:id,name',
                'rejectedBy:id,name',
                'reviewedBy:id,name',
                'cancelledBy:id,name',
                'approvals.unit:id,name',
                'approvals.decidedBy:id,name',
            ])
            ->orderByRaw('COALESCE(submitted_at, created_at) DESC')
            ->orderByDesc('id')
            ->get();

        $canRequestUnitTransfer = $memberRecord->unit_id !== null
            && $pendingUnitTransfer === null
            && ($authorization->can(auth()->user(), 'member.unit-transfer.submit', $organizationContext)
                || ($unitContext !== null && $authorization->can(auth()->user(), 'member.unit-transfer.submit', $unitContext)));

        $activeMembership = $memberRecord->memberships
            ->where('status', 'active')
            ->sortByDesc(fn ($membership) => $membership->starts_at?->timestamp ?? 0)
            ->first();
        
        $membershipForEdit = $activeMembership ?? $memberRecord->memberships->sortByDesc(fn ($membership) => $membership->starts_at?->timestamp ?? 0)->first();

        $profilePhotoUrl = $memberRecord->user?->getFirstMediaUrl('profile-photo');
        $adminNotes = $memberRecord->adminNotes()->with('author')->latest('created_at')->get();
        $canViewPayments = $authorization->can(auth()->user(), 'membership.payment.view', $organizationContext) || ($unitContext !== null && $authorization->can(auth()->user(), 'membership.payment.view', $unitContext));
        $canManagePayments = $authorization->can(auth()->user(), 'membership.payment.receive', $organizationContext) || ($unitContext !== null && $authorization->can(auth()->user(), 'membership.payment.receive', $unitContext));
        if ($canViewPayments) {
            // Bring due mandatory items up to date whenever the payment section
            // is opened. The scheduled command remains the normal daily generator;
            // this also makes the member profile accurate if the scheduler has
            // not run yet today.
           $payments->pendingMemberObligations($memberRecord);
        }

        $paymentObligations = $canViewPayments
            ? $memberRecord->paymentObligations()->where('organization_id', $organization->id)
                ->with(['paymentItem', 'paymentItemRate', 'paymentLines.payment'])
                ->orderByDesc('due_at')->get()
            : collect();

        
        $memberPayments = $canViewPayments
            ? MemberPayment::query()
                ->where('organization_id', $organization->id)
                ->where('member_id', $memberRecord->id)
                ->with(['receivedBy:id,name', 'lines.obligation'])
                ->orderByDesc('received_at')
                ->orderByDesc('id')
                ->get()
            : collect();

        $paymentItems = collect();
        if ($canManagePayments) {
            $membershipForPayments = $memberRecord->memberships()
                ->whereIn('status', [MembershipStatus::ACTIVE, MembershipStatus::DORMANT])
                ->latest('id')
                ->first();
            if ($membershipForPayments) {
                $paymentItems = MemberPaymentItem::query()->where('organization_id', $organization->id)
                    ->where('is_active', true)
                    ->where(function ($query) use ($membershipForPayments) {
                        $query->whereNull('membership_type_id')->orWhere('membership_type_id', $membershipForPayments->membership_type_id);
                    })->with('rates')->orderBy('title')->get();
            }
        }
        $applications = MembershipApplication::query()
            ->where('organization_id', $organization->id)
            ->where(function ($query) use ($memberRecord): void {
                $query->where('member_id', $memberRecord->id)
                    ->orWhere('user_id', $memberRecord->user_id);
            })
            ->with(['membershipType', 'statusHistories'])
            ->latest('created_at')
            ->get();
        $moduleSections = app(MemberProfileSectionExtensionRegistry::class)
            ->sections($organization, $memberRecord);

        // Show only currently active family relationships on the admin profile.
        // Use an explicit query rather than loadMissing so ended relationships
        // cannot leak in through a previously loaded relation.
        $memberRecord->setRelation(
            'dependants',
            $memberRecord->dependants()
                ->wherePivotNull('ended_at')
                ->with('media')
                ->orderBy('member_dependants.first_name')
                ->orderBy('member_dependants.last_name')
                ->get()
        );

        $activeSpouseRelationship = MemberRelationship::query()
            ->whereIn('relationship_type', ['spouse', 'spouse_of'])
            ->whereNull('ended_at')
            ->where(fn ($query) => $query->where('member_id', $memberRecord->id)->orWhere('related_member_id', $memberRecord->id))
            ->first();
        $activeSpouseId = $activeSpouseRelationship
            ? ((int) $activeSpouseRelationship->member_id === (int) $memberRecord->id
                ? $activeSpouseRelationship->related_member_id
                : $activeSpouseRelationship->member_id)
            : null;
        $activeSpouse = $activeSpouseId
            ? Member::query()->where('organization_id', $organization->id)->with(['user', 'memberships'])->find($activeSpouseId)
            : null;
        $pendingSpouseInvitation = SpouseMembershipInvitation::query()
            ->where('organization_id', $organization->id)
            ->where('inviter_member_id', $memberRecord->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();
        $pendingSpouseRequest = SpouseRelationshipRequest::query()
            ->where('organization_id', $organization->id)
            ->where('status', 'pending')
            ->where(fn ($query) => $query->where('requester_member_id', $memberRecord->id)->orWhere('target_member_id', $memberRecord->id))
            ->with(['targetMember.user', 'application.user'])
            ->latest('id')
            ->first();
        $eligibleSpouseMembers = Member::query()
            ->where('organization_id', $organization->id)
            ->whereKeyNot($memberRecord->id)
            ->whereHas('memberships', fn ($query) => $query->where('status', 'active'))
            ->whereHas('user')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('member_relationships')
                    ->whereNull('ended_at')->whereIn('relationship_type', ['spouse', 'spouse_of'])
                    ->where(function ($pair): void {
                        $pair->whereColumn('member_relationships.member_id', 'members.id')
                            ->orWhereColumn('member_relationships.related_member_id', 'members.id');
                    });
            })
            ->with('user')->orderBy('id')->limit(200)->get();


        return response()
            ->view('member::organization.admin-member-profile', compact(
                'organization', 'memberRecord', 'canRequestUnitTransfer', 'pendingUnitTransfer', 'unitTransferHistory', 'activeMembership', 'membershipForEdit', 'profilePhotoUrl', 'canEdit',
                'adminNotes', 'paymentObligations', 'memberPayments', 'paymentItems', 'canViewPayments', 'canManagePayments', 'applications', 'moduleSections',
                'emergencyContacts', 'identificationDocuments', 'activeSpouse', 'pendingSpouseInvitation', 'pendingSpouseRequest', 'eligibleSpouseMembers'
            ))
            ->header('Cache-Control', 'private, no-store');
    }

    public function addPaymentObligation(Request $request, int $member, CurrentOrganization $currentOrganization, AuthorizationService $authorization, MemberPaymentService $payments): RedirectResponse
    {
        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember($member, $currentOrganization, $authorization, 'view');
        $allowed = $authorization->can($request->user(), 'membership.payment.receive', new AuthorizationContext((int) $organization->id))
            || ($unitContext !== null && $authorization->can($request->user(), 'membership.payment.receive', $unitContext));
        abort_unless($allowed, 403);
        $validated = $request->validate(['payment_item_id' => ['required', 'integer'], 'due_at' => ['required', 'date']]);
        $payments->createMemberObligation($memberRecord, (int) $validated['payment_item_id'], $validated['due_at']);
        return redirect()->route('member.profile', $memberRecord->id)->with('status', 'Payment obligation added successfully.');
    }

    public function collectMemberPayment(Request $request, int $member, CurrentOrganization $currentOrganization, AuthorizationService $authorization, MemberPaymentService $payments): RedirectResponse
    {
        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember($member, $currentOrganization, $authorization, 'view');
        $allowed = $authorization->can($request->user(), 'membership.payment.receive', new AuthorizationContext((int) $organization->id))
            || ($unitContext !== null && $authorization->can($request->user(), 'membership.payment.receive', $unitContext));
        abort_unless($allowed, 403);
        $validated = $request->validate([
            'obligation_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', 'string', 'in:cash,bank_transfer,card,cheque,online,other'],
            'reference' => ['nullable', 'string', 'max:150'],
            'received_at' => ['required', 'date'],
        ]);
        $obligation = MemberPaymentObligation::query()->where('organization_id', $organization->id)
            ->where('member_id', $memberRecord->id)->whereKey($validated['obligation_id'])
            ->whereIn('status', [MemberPaymentObligationStatus::PENDING, MemberPaymentObligationStatus::PARTIALLY_PAID])->firstOrFail();
        $unitId = $memberRecord->unit_id;
        $isOrganizationCollector = $authorization->can($request->user(), 'membership.payment.receive', new AuthorizationContext((int) $organization->id));
        $payment = $payments->recordPayment([$obligation], $request->user(), $isOrganizationCollector ? 'organization' : 'unit', $isOrganizationCollector ? (int) $organization->id : $unitId,
            $validated['payment_method'], $validated['reference'] ?? null,
            ['source' => 'admin_member_profile', 'received_at' => $validated['received_at']],
            [$obligation->id => (float) $validated['amount']]);
        return redirect()->route('member.profile', $memberRecord->id)->with('status', 'Payment recorded. Receipt number: '.$payment->receipt_number);
    }

    /**
     * Stream a member identification proof only after resolving the member in
     * the current organization and checking the caller's member-view access.
     */
    public function document(
        int $member,
        int $identification,
        string $side,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ): StreamedResponse {
        [, $memberRecord] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'view',
        );

        abort_unless(in_array($side, ['document', 'front', 'back'], true), 404);

        $record = UserIdentification::query()
            ->where('user_id', $memberRecord->user_id)
            ->whereKey($identification)
            ->firstOrFail();

        $media = $record->getMedia('identification-documents')
            ->first(fn ($item) => $item->getCustomProperty('document_side') === $side);

        abort_unless($media, 404);
        abort_unless(Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()), 404);

        return response()->stream(function () use ($media): void {
            $stream = Storage::disk($media->disk)->readStream($media->getPathRelativeToRoot());
            abort_unless(is_resource($stream), 404);
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . addslashes($media->file_name) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Stream a dependant's profile photo after checking tenant, member access,
     * and that the dependant is actively linked to this member.
     */
    public function dependantPhoto(
        int $member,
        int $dependant,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ) {
        [, $memberRecord] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'view',
        );

        $record = $memberRecord->dependants()
            ->wherePivotNull('ended_at')
            ->where('member_dependants.id', $dependant)
            ->firstOrFail();

        $media = $record->getFirstMedia('profile-photo');
        abort_unless($media && is_file($media->getPath()), 404);

        return response()->file($media->getPath(), [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Add a dependant and an active relationship from the admin member profile. */
    public function storeDependant(
        Request $request,
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        MemberDependantService $dependantService,
        MemberDependantRelationshipService $relationshipService,
    ): RedirectResponse {
        [$organization, $memberRecord] = $this->resolveAuthorizedMember(
            $member, $currentOrganization, $authorization, 'edit'
        );

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'string', 'max:50'],
            'relationship_type' => ['required', 'string', 'in:child,parent,sibling,guardian,other'],
            'started_at' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        try {
            DB::transaction(function () use ($organization, $memberRecord, $validated, $dependantService, $relationshipService): void {
                $dependant = $dependantService->create(
                    organizationId: (int) $organization->id,
                    data: [
                        'first_name' => $validated['first_name'],
                        'middle_name' => $validated['middle_name'] ?? null,
                        'last_name' => $validated['last_name'] ?? null,
                        'date_of_birth' => $validated['date_of_birth'] ?? null,
                        'gender' => $validated['gender'] ?? null,
                    ],
                );

                $relationshipService->add(
                    member: $memberRecord,
                    dependant: $dependant,
                    relationshipType: $validated['relationship_type'],
                    startedAt: $validated['started_at'] ?? null,
                );
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['relationship_type' => $exception->getMessage()])->withInput();
        }

        return redirect()->route('member.profile', $memberRecord->id)->with('status', 'Dependant added successfully.');
    }

    /** Update a dependant and its active relationship from the admin profile. */
    public function updateDependant(
        Request $request,
        int $member,
        int $dependant,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        MemberDependantService $dependantService,
        MemberDependantRelationshipService $relationshipService,
    ): RedirectResponse {
        [$organization, $memberRecord] = $this->resolveAuthorizedMember(
            $member, $currentOrganization, $authorization, 'edit'
        );

        $dependantRecord = $memberRecord->dependants()
            ->wherePivotNull('ended_at')
            ->where('member_dependants.organization_id', $organization->id)
            ->where('member_dependants.id', $dependant)
            ->firstOrFail();

        $relationship = MemberDependantRelationship::query()
            ->where('member_id', $memberRecord->id)
            ->where('dependant_id', $dependantRecord->id)
            ->whereNull('ended_at')
            ->firstOrFail();

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'string', 'max:50'],
            'relationship_type' => ['required', 'string', 'in:child,parent,sibling,guardian,other'],
            'started_at' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        try {
            DB::transaction(function () use ($dependantService, $relationshipService, $dependantRecord, $relationship, $validated): void {
                $dependantService->update($dependantRecord, [
                    'first_name' => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name' => $validated['last_name'] ?? null,
                    'date_of_birth' => $validated['date_of_birth'] ?? null,
                    'gender' => $validated['gender'] ?? null,
                ]);

                $relationshipService->update(
                    relationship: $relationship,
                    relationshipType: $validated['relationship_type'],
                    startedAt: $validated['started_at'] ?? null,
                );
            });
        } catch (\DomainException $exception) {
            return back()->withErrors(['relationship_type' => $exception->getMessage()])->withInput();
        }

        return redirect()->route('member.profile', $memberRecord->id)->with('status', 'Dependant updated successfully.');
    }

    /** End both directions of an active spouse relationship from the admin member profile. */
    public function disconnectSpouse(
        int $member,
        int $spouse,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ): RedirectResponse {
        [$organization, $memberRecord] = $this->resolveAuthorizedMember(
            $member, $currentOrganization, $authorization, 'edit'
        );

        $spouseRecord = Member::query()
            ->where('organization_id', $organization->id)
            ->findOrFail($spouse);

        abort_if((int) $memberRecord->id === (int) $spouseRecord->id, 422, 'A member cannot be their own spouse.');

        $relationships = MemberRelationship::query()
            ->where('relationship_type', 'spouse')
            ->whereNull('ended_at')
            ->where(function ($query) use ($memberRecord, $spouseRecord): void {
                $query->where(function ($pair) use ($memberRecord, $spouseRecord): void {
                    $pair->where('member_id', $memberRecord->id)
                        ->where('related_member_id', $spouseRecord->id);
                })->orWhere(function ($pair) use ($memberRecord, $spouseRecord): void {
                    $pair->where('member_id', $spouseRecord->id)
                        ->where('related_member_id', $memberRecord->id);
                });
            });

        abort_unless((clone $relationships)->exists(), 404);

        DB::transaction(function () use ($relationships): void {
            $relationships->update(['ended_at' => now()->toDateString()]);
        });

        return redirect()
            ->route('member.profile', $memberRecord->id)
            ->with('status', 'Spouse relationship disconnected. Relationship history has been preserved.');
    }

    /** Remove a dependant from the active family list by ending the relationship; preserve history. */
    public function destroyDependant(
        int $member,
        int $dependant,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        MemberDependantRelationshipService $relationshipService,
    ): RedirectResponse {
        [, $memberRecord] = $this->resolveAuthorizedMember(
            $member, $currentOrganization, $authorization, 'edit'
        );

        $dependantRecord = $memberRecord->dependants()
            ->wherePivotNull('ended_at')
            ->where('member_dependants.id', $dependant)
            ->firstOrFail();

        $relationship = MemberDependantRelationship::query()
            ->where('member_id', $memberRecord->id)
            ->where('dependant_id', $dependantRecord->id)
            ->whereNull('ended_at')
            ->firstOrFail();

        try {
            $relationshipService->end($relationship);
        } catch (\DomainException $exception) {
            return back()->withErrors(['family' => $exception->getMessage()]);
        }

        return redirect()->route('member.profile', $memberRecord->id)->with('status', 'Dependant removed from the active family list. Relationship history has been preserved.');
    }

    public function downloadPdf(
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ) {
        [$organization, $memberRecord] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'view'
        );

        $memberRecord->loadMissing([
            'user.details',
            'user.addresses',
            'user.phoneNumbers',
            'user.emergencyContacts',
            'unit',
            'memberships.membershipType',
        ]);

        // Match the profile page: only active dependant relationships are shown.
        $memberRecord->setRelation(
            'dependants',
            $memberRecord->dependants()
                ->wherePivotNull('ended_at')
                ->with('media')
                ->orderBy('member_dependants.first_name')
                ->orderBy('member_dependants.last_name')
                ->get()
        );

        $activeMembership = $memberRecord->memberships
            ->where('status', 'active')
            ->sortByDesc(fn ($membership) => $membership->starts_at?->timestamp ?? 0)
            ->first();

        $identificationDocuments = UserIdentification::query()
            ->where('user_id', $memberRecord->user_id)
            ->with(['identificationType', 'media'])
            ->orderBy('id')
            ->get();

        $paymentObligations = $memberRecord->paymentObligations()
            ->where('organization_id', $organization->id)
            ->orderByDesc('due_at')
            ->get();

        $applications = MembershipApplication::query()
            ->where('organization_id', $organization->id)
            ->where(function ($query) use ($memberRecord): void {
                $query->where('member_id', $memberRecord->id)
                    ->orWhere('user_id', $memberRecord->user_id);
            })
            ->with(['membershipType', 'statusHistories.actor'])
            ->latest('created_at')
            ->get();

        $moduleSections = app(MemberProfileSectionExtensionRegistry::class)
            ->sections($organization, $memberRecord);

        // Embed the private profile photo as data so the PDF does not need a public URL.
        $profilePhotoData = null;
        $profilePhoto = $memberRecord->user?->getFirstMedia('profile-photo');
        if ($profilePhoto && is_file($profilePhoto->getPath())) {
            $mime = $profilePhoto->mime_type ?: 'image/jpeg';
            $profilePhotoData = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($profilePhoto->getPath()));
        }

        $pdf = Pdf::loadView('member::organization.admin-member-profile-pdf', [
            'organization' => $organization,
            'memberRecord' => $memberRecord,
            'activeMembership' => $activeMembership,
            'identificationDocuments' => $identificationDocuments,
            'paymentObligations' => $paymentObligations,
            'applications' => $applications,
            'moduleSections' => $moduleSections,
            'profilePhotoData' => $profilePhotoData,
        ])->setPaper('a4');

        $safeMemberNumber = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) ($memberRecord->membership_number ?: $memberRecord->id));

        return $pdf->download('member-profile-'.$safeMemberNumber.'.pdf')
            ->withHeaders([
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]);
    }

    public function edit(int $member, CurrentOrganization $currentOrganization, AuthorizationService $authorization)
    {
        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember($member, $currentOrganization, $authorization, 'edit');

        $organizationContext = new AuthorizationContext((int) $organization->id);
        $canEdit = $authorization->can(auth()->user(), 'members.update', $organizationContext)
            || ($unitContext !== null && $authorization->can(auth()->user(), 'members.update', $unitContext));
        abort_unless($canEdit, 403);

        $user = $memberRecord->user?->loadMissing(['details', 'phoneNumbers', 'emergencyContacts', 'addresses']);
        $profilePhotoUrl = $user?->getFirstMediaUrl('profile-photo');

        // Build the complete country list from libphonenumber rather than a
        // hand-maintained subset. The ISO code is the submitted value; the
        // country name and calling code are both available for searching.
        $phoneUtil = PhoneNumberUtil::getInstance();
        $countryNames = require module_path('Member', 'resources/data/country-names.php');
        $countries = collect($phoneUtil->getSupportedRegions())
            ->filter(fn (string $region): bool => preg_match('/^[A-Z]{2}$/', $region) === 1)
            ->mapWithKeys(function (string $region) use ($phoneUtil): array {
                // Do not assume PHP's Intl extension is installed. Prefer
                // Symfony Intl when available, then PHP Locale, and finally
                // fall back to the ISO region code without breaking the page.
                $name = $countryNames[$region] ?? $region;

                if (class_exists(\Symfony\Component\Intl\Countries::class)) {
                    try {
                        $name = \Symfony\Component\Intl\Countries::getName($region) ?: $region;
                    } catch (\Throwable) {
                        $name = $region;
                    }
                } elseif (class_exists(\Locale::class)) {
                    try {
                        $name = \Locale::getDisplayRegion('und_'.$region, app()->getLocale()) ?: $region;
                    } catch (\Throwable) {
                        $name = $region;
                    }
                }

                return [
                    $region => [
                        'name' => $name,
                        'calling_code' => (string) $phoneUtil->getCountryCodeForRegion($region),
                    ],
                ];
            })
            ->filter(fn (array $country): bool => $country['calling_code'] !== '0')
            ->sortBy('name');
        $callingCodes = $countries->map(fn (array $country): string => $country['calling_code'])->all();

        $detectCountry = static function (?string $number, ?string $fallback = 'IN') use ($phoneUtil): string {
            $number = trim((string) $number);
            if ($number !== '') {
                try {
                    $parsed = $phoneUtil->parse($number, str_starts_with($number, '+') ? null : ($fallback ?: 'IN'));
                    $region = $phoneUtil->getRegionCodeForNumber($parsed);
                    if (is_string($region) && preg_match('/^[A-Z]{2}$/', $region) === 1) {
                        return $region;
                    }
                } catch (\Throwable) {
                    // Keep the saved country selection when a legacy number is not parseable.
                }
            }
            return $fallback ?: 'IN';
        };
        $savedPrimaryPhoneCountry = $user?->phoneNumbers?->firstWhere('is_primary', true)?->country_iso2 ?: 'IN';
        $phoneCountry = old('phone_country_iso2', $detectCountry($user?->phone, $savedPrimaryPhoneCountry));
        $whatsappCountry = old('whatsapp_country_iso2', $detectCountry(
            $user?->details?->whatsapp_calling_code && $user?->details?->whatsapp
                ? '+'.ltrim((string) $user->details->whatsapp_calling_code, '+').preg_replace('/\D+/', '', (string) $user->details->whatsapp)
                : null,
            $phoneCountry,
        ));
        $homeContactCountry = old('home_contact_country_iso2', $user?->details?->home_contact_country_iso2 ?: $phoneCountry);

        return response()
            ->view('member::organization.admin-member-profile-edit', compact('organization', 'memberRecord', 'profilePhotoUrl', 'countries', 'callingCodes', 'phoneCountry', 'whatsappCountry', 'homeContactCountry'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(
        UpdateMemberProfileRequest $request,
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        MemberProfileService $profiles,
    ): RedirectResponse {
        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember($member, $currentOrganization, $authorization, 'edit');

        $organizationContext = new AuthorizationContext((int) $organization->id);
        $canEdit = $authorization->can(auth()->user(), 'members.update', $organizationContext)
            || ($unitContext !== null && $authorization->can(auth()->user(), 'members.update', $unitContext));
        abort_unless($canEdit, 403);

        $validated = $request->validated();

        Validator::make($validated, [
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($memberRecord->user_id),
            ],
        ])->validate();

        // MemberProfileService handles the uploaded profile photo as part of the
        // profile update. Do not process the same temporary upload a second time.
        $profiles->update($memberRecord, $validated);

        return redirect()
            ->route('member.profile', $memberRecord->id)
            ->with('status', 'Member profile updated successfully.');
    }

    public function editMembership(
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ) {
        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'edit',
        );

        $organizationContext = new AuthorizationContext((int) $organization->id);
        $canEdit = $authorization->can(auth()->user(), 'members.update', $organizationContext)
            || ($unitContext !== null && $authorization->can(auth()->user(), 'members.update', $unitContext));
        abort_unless($canEdit, 403);

        $membershipRecord = $memberRecord->memberships
            ->sortByDesc(fn ($membership) => $membership->starts_at?->timestamp ?? 0)
            ->first();

        return response()
            ->view('member::organization.admin-member-membership-edit', [
                'organization' => $organization,
                'memberRecord' => $memberRecord,
                'membershipRecord' => $membershipRecord,
                'statuses' => MembershipStatus::cases(),
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function updateMembership(
        Request $request,
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ): RedirectResponse {
        [$organization, $memberRecord, $unitContext] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'edit',
        );

        $organizationContext = new AuthorizationContext((int) $organization->id);
        $canEdit = $authorization->can(auth()->user(), 'members.update', $organizationContext)
            || ($unitContext !== null && $authorization->can(auth()->user(), 'members.update', $unitContext));
        abort_unless($canEdit, 403);

        $membershipRecord = $memberRecord->memberships
            ->sortByDesc(fn ($membership) => $membership->starts_at?->timestamp ?? 0)
            ->first();

        $validated = $request->validate([
            'membership_number' => [
                'required', 'string', 'max:255',
                Rule::unique('members', 'membership_number')
                    ->where(fn ($query) => $query->where('organization_id', $organization->id))
                    ->ignore($memberRecord->id),
            ],
            'status' => ['nullable', Rule::in(array_column(MembershipStatus::cases(), 'value'))],
            'status_reason' => [
                'nullable', 'string', 'max:2000',
                function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                    if (in_array($request->input('status'), ['suspended', 'deceased'], true) && trim((string) $value) === '') {
                        $fail('Please provide a reason when suspending or marking a member as deceased.');
                    }
                },
            ],
        ]);

        DB::transaction(function () use ($memberRecord, $membershipRecord, $validated): void {
            $memberRecord->membership_number = trim($validated['membership_number']);
            $memberRecord->save();

            // A member may not yet have a membership record. In that case, the
            // membership number can still be maintained, but no status is changed.
            if ($membershipRecord && isset($validated['status'])) {
                $membershipRecord->status = $validated['status'];
                $membershipRecord->status_reason = trim((string) ($validated['status_reason'] ?? '')) ?: null;
                $membershipRecord->status_reason_code = $validated['status'] === MembershipStatus::ACTIVE->value
                    ? null
                    : 'manual';
                $membershipRecord->save();
            }
        });

        return redirect()
            ->route('member.profile', $memberRecord->id)
            ->with('status', 'Membership details updated successfully.');
    }

    /**
     * Save a module-contributed member profile section (for example, Saradhi details).
     * The owning module validates and persists its own fields through the extension contract.
     */
    public function updateModuleSection(
        Request $request,
        int $member,
        string $module,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        MemberProfileSectionExtensionRegistry $extensions,
    ): RedirectResponse {
        [$organization, $memberRecord] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'edit'
        );

        $extensions->update($module, $request, $organization, $memberRecord);

        return redirect()
            ->route('member.profile', $memberRecord->id)
            ->with('status', ucfirst($module).' profile details updated successfully.');
    }

    public function storeNote(
        Request $request,
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ): RedirectResponse {
        [$organization, $memberRecord] = $this->resolveAuthorizedMember(
            $member,
            $currentOrganization,
            $authorization,
            'edit'
        );

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        AdminMemberNote::query()->create([
            'organization_id' => $organization->id,
            'member_id' => $memberRecord->id,
            'author_user_id' => auth()->id(),
            'body' => trim($validated['body']),
        ]);

        return redirect()
            ->route('member.profile', $memberRecord->id)
            ->with('status', 'Admin note added successfully.');
    }

    /** @return array{0: Organization, 1: Member, 2: ?AuthorizationContext} */
    private function resolveAuthorizedMember(
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        string $access,
    ): array {
        $organization = $currentOrganization->get();
        abort_unless($organization instanceof Organization, 404);

        // Resolve the member inside the active tenant before checking permissions.
        $memberRecord = Member::query()
            ->where('organization_id', $organization->id)
            ->with([
                'user.details', 'user.addresses', 'user.phoneNumbers', 'user.emergencyContacts',
                'unit', 'memberships.membershipType',
            ])
            ->findOrFail($member);

        $user = auth()->user();
        abort_unless($user, 403);

        $organizationContext = new AuthorizationContext((int) $organization->id);
        $permission = $access === 'edit' ? 'members.update' : 'members.view';
        $canViewOrganization = $authorization->can($user, $permission, $organizationContext)
            || ($access === 'view' && $authorization->can($user, 'members.manage', $organizationContext));

        $unitContext = $memberRecord->unit_id
            ? new AuthorizationContext((int) $organization->id, (int) $memberRecord->unit_id)
            : null;
        $canViewUnit = $unitContext !== null && (
            $authorization->can($user, $permission, $unitContext)
            || ($access === 'view' && $authorization->can($user, 'members.manage', $unitContext))
        );

        abort_unless($canViewOrganization || $canViewUnit, 403);

        return [$organization, $memberRecord, $unitContext];
    }
}
