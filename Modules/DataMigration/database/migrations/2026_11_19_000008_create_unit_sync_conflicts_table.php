<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_sync_conflicts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignId('inbox_id')->nullable()->constrained('unit_sync_inbox')->nullOnDelete();
            $table->foreignId('outbox_id')->nullable()->constrained('unit_sync_outbox')->nullOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->string('source_system', 50);
            $table->string('conflict_type', 60);
            $table->json('incoming_payload')->nullable();
            $table->json('current_payload')->nullable();
            $table->string('status', 20)->default('open');
            $table->string('resolution', 60)->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status', 'created_at'], 'unit_sync_conflicts_review_idx');
            $table->index(['organization_id', 'unit_id'], 'unit_sync_conflicts_unit_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_sync_conflicts');
    }
};
