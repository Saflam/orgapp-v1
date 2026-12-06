<?php

namespace Modules\Member\Http\Controllers\Web;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Services\AuthorizationService;
use Modules\Core\Services\OrganizationModuleService;
use Modules\Member\Models\Member;

class MemberSearchPhotoController
{
    public function show(
        Request $request,
        int $member,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
        OrganizationModuleService $modules,
    ) {
        $organization = $currentOrganization->get();
        $user = $request->user();
        $context = new AuthorizationContext((int) $organization->id);
        $permissionModules = [
            'members.view' => 'Member',
            'committee.view' => 'Committee',
            'committee.manage' => 'Committee',
            'committee.memberships.view' => 'Committee',
            'committee.memberships.manage' => 'Committee',
            'events.invitations.send' => 'Events',
            'events.volunteers.manage' => 'Events',
        ];

        $canView = $user && collect($permissionModules)->contains(
            fn (string $module, string $permission): bool => $modules->isEnabled($organization, $module)
                && $authorization->can($user, $permission, $context)
        );
        abort_unless($canView, 403);

        $memberRecord = Member::query()
            ->where('organization_id', $organization->id)
            ->with('user')
            ->findOrFail($member);
        $media = $memberRecord->user?->getFirstMedia('profile-photo');
        abort_unless($media, 404);

        $disk = Storage::disk($media->disk);
        $path = $media->getPathRelativeToRoot();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $media->file_name, [
            'Content-Type' => $media->mime_type ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
