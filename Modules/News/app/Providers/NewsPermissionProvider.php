<?php

namespace Modules\News\Providers;

use Modules\Core\Contracts\PermissionProvider;

class NewsPermissionProvider implements PermissionProvider
{
    public function permissions(): array
    {
        $definitions = [
            'view' => 'View news administration and news records.',
            'create' => 'Create news items.',
            'update' => 'Edit news items.',
            'delete' => 'Delete news items.',
            'publish' => 'Publish news immediately.',
            'schedule' => 'Schedule and reschedule news publication.',
            'unpublish' => 'Unpublish published news.',
            'archive' => 'Archive and restore news.',
            'manage_categories' => 'Manage news categories and tags.',
            'manage_media' => 'Upload, replace and remove news images.',
            'manage_audiences' => 'Configure restricted news audiences.',
            'reorder' => 'Change the manual news listing order.',
            'pin' => 'Pin and unpin news items.',
            'view_revisions' => 'View news revision history.',
            'restore_revision' => 'Restore an earlier news revision.',
            'view_analytics' => 'View news readership and engagement analytics.',
            'manage_comments' => 'Moderate news comments.',
        ];

        $permissions = [];
        foreach ($definitions as $suffix => $description) {
            $permissions[] = [
                'module' => 'news',
                'name' => ucwords(str_replace('_', ' ', $suffix)).' News',
                'code' => 'news.'.$suffix,
                'description' => $description,
            ];
        }

        return $permissions;
    }
}
