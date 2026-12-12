<?php

namespace Modules\Banners\Http\Controllers\Web;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Services\AuthorizationService;

class BannerManagementPageController extends Controller
{
    private const ACCESS_PERMISSIONS = [
        'banners.view',
        'banners.create',
        'banners.update',
        'banners.publish',
        'banners.delete',
        'banners.schedule',
        'banners.unpublish',
        'banners.archive',
        'banners.manage_categories',
        'banners.manage_audiences',
        'banners.reorder',
        'banners.pin',
        'banners.view_revisions',
        'banners.restore_revision',
        'banners.view_analytics',
        'banners.manage_comments',
        'banners.manage_media',
    ];

    public function __invoke(
        Request $request,
        CurrentOrganization $currentOrganization,
        AuthorizationService $authorization,
    ) {
        $organization = $currentOrganization->get();

        abort_unless($organization instanceof Organization, 404, 'Organization not found.');

        $context = new AuthorizationContext((int) $organization->id);
        $canAccess = collect(self::ACCESS_PERMISSIONS)->contains(
            fn (string $permission): bool => $authorization->can(
                $request->user(),
                $permission,
                $context,
            )
        );

        abort_unless($canAccess, 403);

        $permissions = [];
        foreach (self::ACCESS_PERMISSIONS as $permission) {
            $permissions[$permission] = $authorization->can(
                $request->user(),
                $permission,
                $context,
            );
        }

        return view('banners::index', [
            'organization' => $organization,
            'bannerPermissions' => $permissions,
        ]);
    }
}
