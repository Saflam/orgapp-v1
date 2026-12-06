<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_invitee_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('slug', 120);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'slug'], 'event_invitee_types_org_slug_unique');
            $table->index(['organization_id', 'is_active']);
        });

        Schema::create('event_audience_selections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->unsignedBigInteger('event_id');
            $table->string('audience_type', 50);
            $table->unsignedBigInteger('selection_id')->nullable();
            $table->json('configuration')->nullable();
            $table->timestamps();
            $table->foreign(['organization_id', 'event_id'], 'event_audience_org_event_fk')
                ->references(['organization_id', 'id'])->on('events')->cascadeOnDelete();
            $table->index(['organization_id', 'event_id', 'audience_type'], 'event_audience_lookup_idx');
        });

        Schema::create('event_audience_member_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->unsignedBigInteger('event_id');
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->string('action', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->foreign(['organization_id', 'event_id'], 'event_audience_override_org_event_fk')
                ->references(['organization_id', 'id'])->on('events')->cascadeOnDelete();
            $table->unique(['event_id', 'member_id', 'action'], 'event_audience_override_unique');
            $table->index(['organization_id', 'event_id', 'action'], 'eamo_org_event_action_idx');
        });

        Schema::table('event_participants', function (Blueprint $table): void {
            $table->foreignId('invitee_type_id')->nullable()->after('participant_type')
                ->constrained('event_invitee_types')->nullOnDelete();
        });

        $now = now();
        foreach ([
            ['Guest', 'guest', 10], ['Sponsor', 'sponsor', 20], ['VIP', 'vip', 30],
            ['VVIP', 'vvip', 40], ['Media', 'media', 50], ['Unit Guest', 'unit-guest', 60],
            ['Group', 'group', 70], ['Member', 'internal-member', 80],
        ] as [$name, $slug, $sort]) {
            DB::table('event_invitee_types')->insert([
                'organization_id' => null, 'name' => $name, 'slug' => $slug,
                'is_system' => true, 'is_active' => true, 'sort_order' => $sort,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('event_participants', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('invitee_type_id');
        });
        Schema::dropIfExists('event_audience_member_overrides');
        Schema::dropIfExists('event_audience_selections');
        Schema::dropIfExists('event_invitee_types');
    }
};
