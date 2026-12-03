<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'profile_photo_updated_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestamp('profile_photo_updated_at', 6)->nullable()->after('updated_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'profile_photo_updated_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('profile_photo_updated_at');
            });
        }
    }
};
