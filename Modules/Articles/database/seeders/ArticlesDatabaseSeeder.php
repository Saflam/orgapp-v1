<?php

namespace Modules\Articles\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Articles\Providers\ArticlePermissionProvider;
use Modules\Core\Services\PermissionRegistrationService;

class ArticlesDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrationService::class)->register(
            new ArticlePermissionProvider()
        );
    }
}