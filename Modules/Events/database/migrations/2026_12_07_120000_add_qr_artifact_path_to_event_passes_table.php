<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_passes', function (Blueprint $table): void {
            $table->string('qr_artifact_path')->nullable()->after('token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('event_passes', function (Blueprint $table): void {
            $table->dropColumn('qr_artifact_path');
        });
    }
};
