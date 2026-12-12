<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('article_categories', function (Blueprint $table): void {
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

        Schema::create('articles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('last_edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 220);
            $table->string('title_english', 220);
            $table->string('slug', 240);
            $table->longText('content_html');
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
            $table->index(['organization_id', 'title_english']);
            $table->index(
                ['organization_id', 'visibility', 'is_pinned', 'display_order'],
                'articles_visibility_order_idx'
            );
        });

        Schema::create('article_category_pivot', function (Blueprint $table): void {
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('article_category_id')->constrained('article_categories')->cascadeOnDelete();
            $table->primary(['article_id', 'article_category_id']);
        });

        Schema::create('article_audiences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->string('provider', 60);
            $table->string('audience_type', 60);
            $table->unsignedBigInteger('audience_id')->nullable();
            $table->string('audience_key', 160);
            $table->timestamps();
            $table->unique(['article_id', 'audience_key']);
            $table->index(['provider', 'audience_type', 'audience_id']);
        });

        Schema::create('article_audience_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('matched_audiences');
            $table->timestamp('captured_at');
            $table->unique(['article_id', 'user_id']);
            $table->index(['user_id', 'captured_at']);
        });

        Schema::create('article_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('articles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 40)->default('updated');
            $table->json('snapshot');
            $table->timestamps();
            $table->index(['article_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('article_revisions');
        Schema::dropIfExists('article_audience_snapshots');
        Schema::dropIfExists('article_audiences');
        Schema::dropIfExists('article_category_pivot');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('article_categories');
    }
};
