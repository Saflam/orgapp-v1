<?php

namespace Modules\Articles\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Core\Models\Organization;

class ArticleCategory extends Model
{
    protected $fillable = ['organization_id', 'name', 'slug', 'description', 'is_active', 'display_order'];

    protected function casts(): array { return ['is_active' => 'boolean']; }

    public function organization() { return $this->belongsTo(Organization::class); }
    public function articles(): BelongsToMany { return $this->belongsToMany(Article::class, 'article_category_pivot'); }
}
