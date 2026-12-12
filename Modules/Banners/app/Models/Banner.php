<?php

namespace Modules\Banners\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Core\Models\Organization;
use Modules\Banners\Enums\BannerStatus;
use Modules\Banners\Enums\BannerVisibility;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Banner extends Model implements HasMedia
{
    use InteractsWithMedia;
    use SoftDeletes;

    protected $table = 'banners';

    protected $fillable = [
        'organization_id', 'author_id', 'last_edited_by', 'published_by',
        'title', 'slug', 'summary', 'link_type', 'link_url',
        'status', 'visibility', 'published_at', 'scheduled_at',
        'is_pinned', 'display_order', 'notification_enabled', 'seo_title',
        'seo_description', 'metadata',
    ];

    /**
     * Banner images are stored on the private local disk. They are delivered
     * only through the organization- and audience-aware Banner media endpoint.
     */
    public function registerMediaCollections(): void
    {
        $allowedImageTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
        ];

        $this->addMediaCollection('banner-featured')
            ->singleFile()
            ->useDisk('local')
            ->acceptsMimeTypes($allowedImageTypes);
    }

    protected function casts(): array
    {
        return [
            'status' => BannerStatus::class,
            'visibility' => BannerVisibility::class,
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
    public function categories(): BelongsToMany { return $this->belongsToMany(BannerCategory::class, 'banner_category_pivot'); }
    public function audiences(): HasMany { return $this->hasMany(BannerAudience::class); }
    public function audienceSnapshots(): HasMany { return $this->hasMany(BannerAudienceSnapshot::class); }
    public function revisions(): HasMany { return $this->hasMany(BannerRevision::class); }

    public function revisionPayload(): array
    {
        return [
            'title' => $this->title,
            'slug' => $this->slug,
            'summary' => $this->summary,
            'link_type' => $this->link_type,
            'link_url' => $this->link_url,
            'visibility' => $this->visibility?->value,
            'status' => $this->status?->value,
            'published_at' => $this->published_at?->toISOString(),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'is_pinned' => $this->is_pinned,
            'display_order' => $this->display_order,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'category_ids' => $this->categories()->pluck('banner_categories.id')->all(),
        ];
    }
}
