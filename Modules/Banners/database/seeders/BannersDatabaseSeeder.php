<?php

namespace Modules\Banners\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Banners\Providers\BannerPermissionProvider;
use Modules\Core\Services\PermissionRegistrationService;

class BannersDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrationService::class)->register(
            new BannerPermissionProvider()
        );
    }
}
