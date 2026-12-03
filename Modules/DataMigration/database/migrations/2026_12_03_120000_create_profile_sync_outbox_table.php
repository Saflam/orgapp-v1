<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_sync_outbox', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->unsignedBigInteger('organization_id');
            $table->string('entity_type', 50)->default('user_profile');
            $table->string('entity_id', 64);
            $table->string('destination_system', 50)->default('saradhi');
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at'], 'profile_sync_outbox_dispatch_idx');
            $table->index(['organization_id', 'entity_id'], 'profile_sync_outbox_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_sync_outbox');
    }
};
