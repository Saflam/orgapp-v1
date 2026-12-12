<?php

namespace Modules\Articles\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Models\Organization;
use Modules\Articles\Enums\ArticleStatus;
use Modules\Articles\Enums\ArticleVisibility;
use Modules\Articles\Services\ArticleHtmlSanitizer;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Article extends Model implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $table = 'articles';

    protected $fillable = [
        'organization_id', 'author_id', 'last_edited_by', 'published_by',
        'title', 'title_english', 'slug', 'content_html',
        'status', 'visibility', 'published_at', 'scheduled_at',
        'is_pinned', 'display_order', 'notification_enabled', 'seo_title',
        'seo_description', 'metadata',
    ];

    /**
     * Article images are stored on the private local disk. They are delivered
     * only through the organization- and audience-aware Article media endpoint.
     */
    public function registerMediaCollections(): void
    {
        $allowedImageTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
        ];

        $this->addMediaCollection('articles-featured')
            ->singleFile()
            ->useDisk('local')
            ->acceptsMimeTypes($allowedImageTypes);

        $this->addMediaCollection('articles-inline')
            ->useDisk('local')
            ->acceptsMimeTypes($allowedImageTypes);
    }

    /** Sanitize rich HTML before it is persisted. */
    public function setContentHtmlAttribute(?string $value): void
    {
        $this->attributes['content_html'] = app(ArticleHtmlSanitizer::class)
            ->sanitize($value ?? '');
    }

    /** Sanitize legacy records again when content is read. */
    public function getContentHtmlAttribute(?string $value): string
    {
        return app(ArticleHtmlSanitizer::class)->sanitize($value ?? '');
    }

    protected function casts(): array
    {
        return [
            'status' => ArticleStatus::class,
            'visibility' => ArticleVisibility::class,
            'published_at' => 'datetime',
            'scheduled_at' => 'datetime',
            'is_pinned' => 'boolean',
            'notification_enabled' => 'boolean',
            'metadata' => 'array',
        ];
    }

    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
    public function author(): BelongsTo { return $this->belongsTo(User::class, 'author_id'); }
    public function editor(): BelongsTo { return $this->belongsTo(User::class, 'last_edited_by'); }
    public function publisher(): BelongsTo { return $this->belongsTo(User::class, 'published_by'); }
    public function categories(): BelongsToMany { return $this->belongsToMany(ArticleCategory::class, 'article_category_pivot'); }
    public function audiences(): HasMany { return $this->hasMany(ArticleAudience::class); }
    public function audienceSnapshots(): HasMany { return $this->hasMany(ArticleAudienceSnapshot::class); }
    public function revisions(): HasMany { return $this->hasMany(ArticleRevision::class); }

    public function revisionPayload(): array
    {
        return [
            'title' => $this->title,
            'title_english' => $this->title_english,
            'slug' => $this->slug,
            'content_html' => $this->content_html,
            'visibility' => $this->visibility?->value,
            'status' => $this->status?->value,
            'published_at' => $this->published_at?->toISOString(),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'is_pinned' => $this->is_pinned,
            'display_order' => $this->display_order,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'category_ids' => $this->categories()->pluck('article_categories.id')->all(),
        ];
    }
}
