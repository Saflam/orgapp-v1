<?php

namespace Modules\News\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsAudience extends Model
{
    protected $fillable = ['provider', 'audience_type', 'audience_id', 'audience_key'];

    public function news(): BelongsTo { return $this->belongsTo(News::class); }
}
