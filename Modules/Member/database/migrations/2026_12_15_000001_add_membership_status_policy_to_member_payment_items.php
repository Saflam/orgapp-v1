<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('member_payment_items', function (Blueprint $table): void {
            $table->boolean('affects_membership_status')->default(false)->after('reminder_days_after_due');
            $table->unsignedInteger('grace_period_days')->nullable()->after('affects_membership_status');
        });
    }

    public function down(): void
    {
        Schema::table('member_payment_items', function (Blueprint $table): void {
            $table->dropColumn(['affects_membership_status', 'grace_period_days']);
        });
    }
};
