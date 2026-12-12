<?php

namespace Modules\Banners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Core\Models\Organization;

class BannerCategory extends Model
{
    protected $table = 'banner_categories';

    protected $fillable = ['organization_id', 'name', 'slug', 'description', 'is_active', 'display_order'];

    protected function casts(): array { return ['is_active' => 'boolean']; }

    public function organization() { return $this->belongsTo(Organization::class); }
    public function banners(): BelongsToMany { return $this->belongsToMany(Banner::class, 'banner_category_pivot'); }
}
