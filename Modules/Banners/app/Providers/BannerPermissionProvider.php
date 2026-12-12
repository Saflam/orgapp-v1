<?php

namespace Modules\Banners\Providers;

use Modules\Core\Contracts\PermissionProvider;

class BannerPermissionProvider implements PermissionProvider
{
    public function permissions(): array
    {
        $definitions = [
            'view' => 'View banner administration and banner records.',
            'create' => 'Create banner items.',
            'update' => 'Edit banner items.',
            'delete' => 'Delete banner items.',
            'publish' => 'Publish banner immediately.',
            'schedule' => 'Schedule and reschedule banner publication.',
            'unpublish' => 'Unpublish published banner.',
            'archive' => 'Archive and restore banner.',
            'manage_categories' => 'Manage banner categories and tags.',
            'manage_media' => 'Upload, replace and remove banner images.',
            'manage_audiences' => 'Configure restricted banner audiences.',
            'reorder' => 'Change the manual banner listing order.',
            'pin' => 'Pin and unpin banner items.',
            'view_revisions' => 'View banner revision history.',
            'restore_revision' => 'Restore an earlier banner revision.',
            'view_analytics' => 'View banner readership and engagement analytics.',
            'manage_comments' => 'Moderate banner comments.',
        ];

        $permissions = [];
        foreach ($definitions as $suffix => $description) {
            $permissions[] = [
                'module' => 'banners',
                'name' => ucwords(str_replace('_', ' ', $suffix)).' Banner',
                'code' => 'banners.'.$suffix,
                'description' => $description,
            ];
        }

        return $permissions;
    }
}
