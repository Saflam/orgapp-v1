<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Modules\Core\Database\Seeders\CoreDatabaseSeeder;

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
