<?php

namespace Modules\Articles\Http\Controllers\Web;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Models\Organization;
use Modules\Core\Services\AuthorizationService;

class ArticleManagementPageController extends Controller
{
    private const ACCESS_PERMISSIONS = [
        'articles.view',
        'articles.create',
        'articles.update',
        'articles.publish',
        'articles.delete',
        'articles.schedule',
        'articles.unpublish',
        'articles.archive',
        'articles.manage_categories',
        'articles.manage_audiences',
        'articles.reorder',
        'articles.pin',
        'articles.view_revisions',
        'articles.restore_revision',
        'articles.view_analytics',
        'articles.manage_comments',
        'articles.manage_media',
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

        return view('articles::index', [
            'organization' => $organization,
            'articlePermissions' => $permissions,
        ]);
    }
}
