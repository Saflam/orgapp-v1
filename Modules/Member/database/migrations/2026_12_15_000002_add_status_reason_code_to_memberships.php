<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->string('status_reason_code', 50)->nullable()->after('status_reason')->index();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropIndex(['status_reason_code']);
            $table->dropColumn('status_reason_code');
        });
    }
};
