<?php

use Illuminate\Support\Facades\Route;
use Modules\Member\Livewire\MembershipTypeManagement;
use Modules\Member\Livewire\MembershipApplicationManagement;
use Modules\Member\Livewire\MemberPaymentCategoryManagement;
use Modules\Member\Livewire\MemberDirectory;
use Modules\Member\Livewire\MemberUnitTransferManagement;
use Modules\Member\Http\Controllers\Web\MembershipApplicationPageController;
use Modules\Member\Http\Controllers\Web\MembershipApplicationMediaController;
use Modules\Member\Http\Controllers\Api\MembershipApplicationController;
use Modules\Member\Http\Controllers\Web\MemberPortalController;
use Modules\Member\Http\Controllers\Web\AdminMemberProfileController;
use Modules\Member\Http\Controllers\Web\MemberPaymentManagementController;
use Modules\Member\Http\Controllers\Web\MemberSearchPhotoController;
use Modules\Member\Http\Controllers\Web\SpouseRelationshipRequestController;
use Modules\Member\Http\Controllers\Web\AdminSpouseManagementController;

Route::middleware(['auth', 'organization', 'organization.access'])
    ->group(function (): void {
        Route::get('/organization/membership-types', MembershipTypeManagement::class)
            ->name('member.membership-types');
        Route::get('/organization/membership-applications', MembershipApplicationManagement::class)
            ->name('member.membership-applications');
        Route::get('/organization/members', MemberDirectory::class)
            ->middleware('module:Member')
            ->name('member.directory');
        Route::get('/organization/member-unit-transfers', MemberUnitTransferManagement::class)
            ->middleware('module:Member')
            ->name('member.unit-transfers');
        Route::get('/organization/members/{member}/search-photo', [MemberSearchPhotoController::class, 'show'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.search.photo');
        Route::get('/organization/members/{member}', [AdminMemberProfileController::class, 'show'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile');
        Route::post('/organization/members/{member}/payment-obligations', [AdminMemberProfileController::class, 'addPaymentObligation'])
            ->whereNumber('member')->middleware('module:Member')->name('member.profile.payment-obligations.store');
        Route::post('/organization/members/{member}/payments', [AdminMemberProfileController::class, 'collectMemberPayment'])
            ->whereNumber('member')->middleware('module:Member')->name('member.profile.payments.store');
        Route::get('/organization/members/{member}/payment-statement', [\Modules\Member\Http\Controllers\Web\MemberPaymentDocumentController::class, 'statement'])->whereNumber('member')->middleware('module:Member')->name('member.profile.payment-statement');
        Route::post('/organization/members/{member}/payment-statement/email', [\Modules\Member\Http\Controllers\Web\MemberPaymentDocumentController::class, 'sendStatement'])->whereNumber('member')->middleware('module:Member')->name('member.profile.payment-statement.email');
        Route::get('/organization/members/{member}/payments/{payment}/receipt', [\Modules\Member\Http\Controllers\Web\MemberPaymentDocumentController::class, 'receipt'])->whereNumber('member')->whereNumber('payment')->middleware('module:Member')->name('member.profile.payment-receipt');
        Route::post('/organization/members/{member}/payments/{payment}/receipt/email', [\Modules\Member\Http\Controllers\Web\MemberPaymentDocumentController::class, 'emailReceipt'])->whereNumber('member')->whereNumber('payment')->middleware('module:Member')->name('member.profile.payment-receipt.email');
        Route::post('/organization/members/{member}/spouses/invite', [AdminSpouseManagementController::class, 'invite'])
            ->whereNumber('member')->middleware('module:Member')->name('member.profile.spouses.invite');
        Route::post('/organization/members/{member}/spouses/request-existing', [AdminSpouseManagementController::class, 'requestExisting'])
            ->whereNumber('member')->middleware('module:Member')->name('member.profile.spouses.request-existing');
        Route::post('/organization/members/{member}/spouses/{spouse}/disconnect', [AdminMemberProfileController::class, 'disconnectSpouse'])
            ->whereNumber('member')->whereNumber('spouse')->middleware('module:Member')->name('member.profile.spouses.disconnect');
        Route::get('/organization/members/{member}/dependants/{dependant}/photo', [AdminMemberProfileController::class, 'dependantPhoto'])
            ->whereNumber('member')
            ->whereNumber('dependant')
            ->middleware('module:Member')
            ->name('member.profile.dependant-photo');
        Route::post('/organization/members/{member}/dependants', [AdminMemberProfileController::class, 'storeDependant'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.dependants.store');
        Route::put('/organization/members/{member}/dependants/{dependant}', [AdminMemberProfileController::class, 'updateDependant'])
            ->whereNumber('member')
            ->whereNumber('dependant')
            ->middleware('module:Member')
            ->name('member.profile.dependants.update');
        Route::delete('/organization/members/{member}/dependants/{dependant}', [AdminMemberProfileController::class, 'destroyDependant'])
            ->whereNumber('member')
            ->whereNumber('dependant')
            ->middleware('module:Member')
            ->name('member.profile.dependants.destroy');
        Route::get('/organization/members/{member}/documents/{identification}/{side}', [AdminMemberProfileController::class, 'document'])
            ->whereNumber('member')
            ->whereNumber('identification')
            ->whereIn('side', ['document', 'front', 'back'])
            ->middleware('module:Member')
            ->name('member.profile.document');
        Route::get('/organization/members/{member}/pdf', [AdminMemberProfileController::class, 'downloadPdf'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.pdf');
        Route::get('/organization/members/{member}/edit', [AdminMemberProfileController::class, 'edit'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.edit');
        Route::put('/organization/members/{member}', [AdminMemberProfileController::class, 'update'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.update');
        Route::get('/organization/members/{member}/membership/edit', [AdminMemberProfileController::class, 'editMembership'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.membership.edit');
        Route::put('/organization/members/{member}/membership', [AdminMemberProfileController::class, 'updateMembership'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.membership.update');
        Route::post('/organization/members/{member}/notes', [AdminMemberProfileController::class, 'storeNote'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.profile.notes.store');
        Route::put('/organization/members/{member}/modules/{module}', [AdminMemberProfileController::class, 'updateModuleSection'])
            ->whereNumber('member')
            ->where('module', '[A-Za-z0-9_-]+')
            ->middleware('module:Member')
            ->name('member.profile.module.update');
        Route::get('/organization/membership-applications/{applicationId}/media/{mediaId}', [MembershipApplicationMediaController::class, 'show'])
            ->whereNumber('applicationId')
            ->whereNumber('mediaId')
            ->name('member.membership-application.media');
        Route::get('/organization/payment-categories', MemberPaymentCategoryManagement::class)
            ->name('member.payment-categories');
        Route::get('/organization/member-payments/obligations/{obligation}/modal', [MemberPaymentManagementController::class, 'obligationModal'])
            ->whereNumber('obligation')->middleware('module:Member')->name('member.payments.obligations.modal');
        Route::get('/organization/member-payments', [MemberPaymentManagementController::class, 'index'])
            ->middleware('module:Member')
            ->name('member.payments.index');
        Route::post('/organization/member-payments/members/{member}/collect', [MemberPaymentManagementController::class, 'collect'])
            ->whereNumber('member')
            ->middleware('module:Member')
            ->name('member.payments.collect');
    });

// Member self-service portal. Keep these tenant- and module-scoped in the Member module.
Route::middleware(['auth', 'organization', 'organization.access', 'module:Member'])
    ->group(function (): void {
        Route::get('/member/profile', [MemberPortalController::class, 'show'])
            ->name('organization.member.profile');
        Route::post('/member/profile/spouse-requests', [SpouseRelationshipRequestController::class, 'store'])
            ->name('organization.member.spouse-requests.store');
        Route::post('/member/profile/spouse-requests/{spouseRequest}/cancel', [SpouseRelationshipRequestController::class, 'cancel'])
            ->whereNumber('spouseRequest')
            ->name('organization.member.spouse-requests.cancel');
        Route::post('/member/profile/spouse-requests/{spouseRequest}/respond', [SpouseRelationshipRequestController::class, 'respond'])
            ->whereNumber('spouseRequest')
            ->name('organization.member.spouse-requests.respond');
        Route::get('/member/id-card', [MemberPortalController::class, 'idCard'])
            ->name('organization.member.id-card');

        Route::middleware('permission:members.view')->group(function (): void {
            Route::get('/member/id-card/verify/{member}', [MemberPortalController::class, 'verifyIdCard'])
                ->whereNumber('member')
                ->middleware('signed')
                ->name('organization.member.id-card.verify');

            Route::get('/member/id-card/verify/{member}/dependants/{dependant}', [MemberPortalController::class, 'verifyDependantIdCard'])
                ->whereNumber('member')
                ->whereNumber('dependant')
                ->middleware('signed')
                ->name('organization.member.dependants.id-card.verify');
        });
        Route::post('/member/profile/unit-transfer-requests', [MemberPortalController::class, 'requestUnitTransfer'])
            ->name('organization.member.unit-transfer-requests.store');
        Route::put('/member/profile', [MemberPortalController::class, 'update'])
            ->name('organization.member.profile.update');
        Route::put('/member/profile/modules/{module}', [MemberPortalController::class, 'updateModuleProfile'])
            ->where('module', '[A-Za-z0-9_-]+')
            ->name('organization.member.profile.module.update');
        Route::post('/member/profile/photo', [MemberPortalController::class, 'updatePhoto'])
            ->name('organization.member.profile.photo');
        Route::get('/member/profile/photo', [MemberPortalController::class, 'profilePhoto'])
            ->name('organization.member.profile.photo.show');
        Route::post('/member/profile/dependants', [MemberPortalController::class, 'storeDependant'])
            ->name('organization.member.dependants.store');
        Route::put('/member/profile/dependants/{dependant}', [MemberPortalController::class, 'updateDependant'])
            ->whereNumber('dependant')
            ->name('organization.member.dependants.update');
        Route::delete('/member/profile/dependants/{dependant}', [MemberPortalController::class, 'destroyDependant'])
            ->whereNumber('dependant')
            ->name('organization.member.dependants.destroy');
        Route::post('/member/profile/dependants/{dependant}/documents', [MemberPortalController::class, 'storeDependantDocument'])
            ->whereNumber('dependant')
            ->name('organization.member.dependants.documents.store');
        Route::put('/member/profile/dependants/{dependant}/documents/{identification}', [MemberPortalController::class, 'updateDependantDocument'])
            ->whereNumber('dependant')->whereNumber('identification')
            ->name('organization.member.dependants.documents.update');
        Route::delete('/member/profile/dependants/{dependant}/documents/{identification}', [MemberPortalController::class, 'destroyDependantDocument'])
            ->whereNumber('dependant')->whereNumber('identification')
            ->name('organization.member.dependants.documents.destroy');
        Route::get('/member/profile/dependants/{dependant}/documents/{identification}/{side}', [MemberPortalController::class, 'dependantDocument'])
            ->whereNumber('dependant')->whereNumber('identification')->whereIn('side', ['document', 'front', 'back'])
            ->name('organization.member.dependants.document');
        Route::get('/member/profile/dependants/{dependant}/photo', [MemberPortalController::class, 'dependantPhoto'])
            ->whereNumber('dependant')
            ->name('organization.member.dependants.photo');
        Route::get('/member/profile/dependants/{dependant}/id-card', [MemberPortalController::class, 'dependantIdCard'])
            ->whereNumber('dependant')
            ->name('organization.member.dependants.id-card');
        Route::put('/member/profile/documents/{identification}', [MemberPortalController::class, 'updateProfileDocument'])
    ->whereNumber('identification')
    ->name('organization.member.profile.document.update');
Route::get('/member/profile/documents/{identification}/{side}', [MemberPortalController::class, 'document'])
            ->whereNumber('identification')
            ->whereIn('side', ['document', 'front', 'back'])
            ->name('organization.member.profile.document');
    });

// Organization-facing membership application pages and their browser endpoints.
Route::middleware(['organization', 'auth'])->group(function (): void {
    Route::get('/membership/apply', [MembershipApplicationPageController::class, 'show'])
        ->name('organization.membership.apply');

    Route::middleware(['module:Member'])->group(function (): void {
        Route::get('/membership/apply/configuration', [MembershipApplicationPageController::class, 'configuration'])
            ->name('organization.membership.apply.configuration');

        Route::get('/membership/apply/profile-photo', [MembershipApplicationPageController::class, 'profilePhoto'])
            ->name('organization.membership.apply.profile-photo');

        Route::get('/membership/apply/draft-documents/{mediaId}', [MembershipApplicationPageController::class, 'draftDocument'])
            ->whereNumber('mediaId')
            ->name('organization.membership.apply.draft-document');

        Route::post('/membership/apply/draft', [MembershipApplicationPageController::class, 'saveDraft'])
            ->name('organization.membership.apply.draft');

        Route::get('/membership/apply/spouse-search', [MembershipApplicationController::class, 'searchSpouseMembers'])
            ->name('organization.membership.apply.spouse-search');

        Route::get('/membership/apply/spouse', [MembershipApplicationPageController::class, 'showSpouse'])
            ->name('organization.membership.apply.spouse');
        Route::get('/membership/apply/spouse-invitation/{token}', [MembershipApplicationPageController::class, 'showSpouseInvitation'])
            ->where('token', '[A-Za-z0-9]{64}')
            ->name('organization.membership.apply.spouse-invitation');

        Route::post('/membership/apply/spouse', [MembershipApplicationController::class, 'storeSpouse'])
            ->name('organization.membership.apply.spouse.submit');

        Route::post('/membership/apply', [MembershipApplicationController::class, 'store'])
            ->middleware(\Modules\Member\Http\Middleware\UseAuthenticatedApplicant::class)
            ->name('organization.membership.apply.submit');
    });
});
