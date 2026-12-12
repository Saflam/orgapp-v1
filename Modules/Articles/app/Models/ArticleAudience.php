<?php

namespace Modules\Articles\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleAudience extends Model
{
    protected $fillable = ['provider', 'audience_type', 'audience_id', 'audience_key'];

    public function article(): BelongsTo { return $this->belongsTo(Article::class); }
}
