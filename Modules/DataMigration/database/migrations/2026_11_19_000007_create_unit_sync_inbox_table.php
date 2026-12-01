<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_sync_inbox', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('source_system', 50);
            $table->string('event_id', 100);
            $table->string('entity_type', 50)->default('unit');
            $table->string('source_entity_id', 100)->nullable();
            $table->string('operation', 30);
            $table->json('payload');
            $table->string('status', 20)->default('received');
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'source_system', 'event_id'], 'unit_sync_inbox_source_event_unique');
            $table->index(['organization_id', 'status', 'received_at'], 'unit_sync_inbox_processing_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_sync_inbox');
    }
};
