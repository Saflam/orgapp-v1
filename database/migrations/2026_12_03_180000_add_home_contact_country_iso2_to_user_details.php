<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table): void {
            $table->char('home_contact_country_iso2', 2)->nullable()->after('home_contact');
        });
    }

    public function down(): void
    {
        Schema::table('user_details', function (Blueprint $table): void {
            $table->dropColumn('home_contact_country_iso2');
        });
    }
};
