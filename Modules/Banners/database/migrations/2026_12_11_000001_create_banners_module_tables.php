<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banner_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'is_active', 'display_order']);
        });

        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('last_edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 220);
            $table->string('slug', 240);
            $table->text('summary')->nullable();
            $table->string('link_type', 16)->default('external');
            $table->string('link_url', 2048);
            $table->string('status', 24)->default('draft');
            $table->string('visibility', 24)->default('public');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('notification_enabled')->default(false);
            $table->string('seo_title', 220)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['organization_id', 'slug']);
            $table->index(['organization_id', 'status', 'published_at']);
            $table->index(['organization_id', 'visibility', 'is_pinned', 'display_order']);
            $table->index(['organization_id', 'link_type']);
        });

        Schema::create('banner_category_pivot', function (Blueprint $table): void {
            $table->foreignId('banner_id')->constrained('banners')->cascadeOnDelete();
            $table->foreignId('banner_category_id')->constrained('banner_categories')->cascadeOnDelete();
            $table->primary(['banner_id', 'banner_category_id']);
        });

        Schema::create('banner_audiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('banner_id')->constrained('banners')->cascadeOnDelete();
            $table->string('provider', 60);
            $table->string('audience_type', 60);
            $table->unsignedBigInteger('audience_id')->nullable();
            $table->string('audience_key', 160);
            $table->timestamps();
            $table->unique(['banner_id', 'audience_key']);
            $table->index(['provider', 'audience_type', 'audience_id']);
        });

        Schema::create('banner_audience_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('banner_id')->constrained('banners')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('matched_audiences');
            $table->timestamp('captured_at');
            $table->unique(['banner_id', 'user_id']);
            $table->index(['user_id', 'captured_at']);
        });

        Schema::create('banner_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('banner_id')->constrained('banners')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40)->default('updated');
            $table->json('snapshot');
            $table->timestamps();
            $table->index(['banner_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banner_revisions');
        Schema::dropIfExists('banner_audience_snapshots');
        Schema::dropIfExists('banner_audiences');
        Schema::dropIfExists('banner_category_pivot');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('banner_categories');
    }
};
