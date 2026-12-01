<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_sync_outbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->uuid('event_id')->unique();
            $table->string('entity_type', 50)->default('unit');
            $table->string('entity_id', 64)->nullable();
            $table->string('operation', 30);
            $table->string('origin_system', 50);
            $table->string('destination_system', 50);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'available_at'], 'unit_sync_outbox_dispatch_idx');
            $table->index(['organization_id', 'entity_type', 'entity_id'], 'unit_sync_outbox_entity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_sync_outbox');
    }
};
