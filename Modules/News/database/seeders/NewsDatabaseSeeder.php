<?php

namespace Modules\News\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Services\PermissionRegistrationService;
use Modules\News\Providers\NewsPermissionProvider;

class NewsDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrationService::class)->register(
            new NewsPermissionProvider()
        );
    }
}