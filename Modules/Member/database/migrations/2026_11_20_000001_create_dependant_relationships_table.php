<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dependant_relationships', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dependant_id')
                ->constrained('member_dependants')
                ->cascadeOnDelete();

            $table->foreignId('related_dependant_id')
                ->constrained('member_dependants')
                ->cascadeOnDelete();

            $table->string('relationship_type', 50);

            $table->date('started_at')->nullable();
            $table->date('ended_at')->nullable();

            $table->json('metadata')->nullable();

            $table->timestamps();

            $table->unique(
                ['dependant_id', 'related_dependant_id', 'relationship_type'],
                'dep_rel_pair_type_unique'
            );

            $table->index(
                ['dependant_id', 'relationship_type'],
                'dep_rel_dependant_type_idx'
            );

            $table->index(
                ['related_dependant_id', 'relationship_type'],
                'dep_rel_related_type_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dependant_relationships');
    }
};