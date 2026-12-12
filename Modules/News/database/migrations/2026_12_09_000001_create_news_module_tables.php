<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('news_categories', function (Blueprint $table): void {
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

        Schema::create('news', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('last_edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 220);
            $table->string('slug', 240);
            $table->text('summary')->nullable();
            $table->longText('content_html');
            $table->string('publishing_location', 180)->nullable();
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
        });

        Schema::create('news_category_pivot', function (Blueprint $table): void {
            $table->foreignId('news_id')->constrained('news')->cascadeOnDelete();
            $table->foreignId('news_category_id')->constrained('news_categories')->cascadeOnDelete();
            $table->primary(['news_id', 'news_category_id']);
        });

        Schema::create('news_audiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('news_id')->constrained('news')->cascadeOnDelete();
            $table->string('provider', 60);
            $table->string('audience_type', 60);
            $table->unsignedBigInteger('audience_id')->nullable();
            $table->string('audience_key', 160);
            $table->timestamps();
            $table->unique(['news_id', 'audience_key']);
            $table->index(['provider', 'audience_type', 'audience_id']);
        });

        Schema::create('news_audience_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('news_id')->constrained('news')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('matched_audiences');
            $table->timestamp('captured_at');
            $table->unique(['news_id', 'user_id']);
            $table->index(['user_id', 'captured_at']);
        });

        Schema::create('news_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('news_id')->constrained('news')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40)->default('updated');
            $table->json('snapshot');
            $table->timestamps();
            $table->index(['news_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_revisions');
        Schema::dropIfExists('news_audience_snapshots');
        Schema::dropIfExists('news_audiences');
        Schema::dropIfExists('news_category_pivot');
        Schema::dropIfExists('news');
        Schema::dropIfExists('news_categories');
    }
};
