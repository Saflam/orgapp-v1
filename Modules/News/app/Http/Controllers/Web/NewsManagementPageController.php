<?php

namespace Modules\News\Http\Controllers\Web;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Services\AuthorizationService;

class NewsManagementPageController extends Controller
{
    private const ACCESS_PERMISSIONS = [
        'news.view',
        'news.create',
        'news.update',
        'news.publish',
        'news.delete',
        'news.schedule',
        'news.unpublish',
        'news.archive',
        'news.manage_categories',
        'news.manage_audiences',
        'news.reorder',
        'news.pin',
        'news.view_revisions',
        'news.restore_revision',
        'news.view_analytics',
        'news.manage_comments',
        'news.manage_media',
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

        return view('news::index', [
            'organization' => $organization,
            'newsPermissions' => $permissions,
        ]);
    }
}
