<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\CoreDatabaseSeeder;
use Modules\Banners\Database\Seeders\BannersDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CoreDatabaseSeeder::class,
            BannersDatabaseSeeder::class,
        ]);

       User::firstOrCreate(
            ['email' => 'safeeraslamc@gmail.com'],
            [
                'name' => 'Safeer Aslam',
                'is_system_admin' => true,
            ],
        );
    }
}
