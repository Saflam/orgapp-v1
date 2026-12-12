<?php

namespace Modules\Articles\Providers;

use Modules\Core\Contracts\PermissionProvider;

class ArticlePermissionProvider implements PermissionProvider
{
    public function permissions(): array
    {
        $definitions = [
            'view' => 'View article administration and article records.',
            'create' => 'Create article items.',
            'update' => 'Edit article items.',
            'delete' => 'Delete article items.',
            'publish' => 'Publish article immediately.',
            'schedule' => 'Schedule and reschedule article publication.',
            'unpublish' => 'Unpublish published article.',
            'archive' => 'Archive and restore article.',
            'manage_categories' => 'Manage article categories and tags.',
            'manage_media' => 'Upload, replace and remove article images.',
            'manage_audiences' => 'Configure restricted article audiences.',
            'reorder' => 'Change the manual article listing order.',
            'pin' => 'Pin and unpin article items.',
            'view_revisions' => 'View article revision history.',
            'restore_revision' => 'Restore an earlier article revision.',
            'view_analytics' => 'View article readership and engagement analytics.',
            'manage_comments' => 'Moderate article comments.',
        ];

        $permissions = [];
        foreach ($definitions as $suffix => $description) {
            $permissions[] = [
                'module' => 'articles',
                'name' => ucwords(str_replace('_', ' ', $suffix)).' Article',
                'code' => 'articles.'.$suffix,
                'description' => $description,
            ];
        }

        return $permissions;
    }
}
