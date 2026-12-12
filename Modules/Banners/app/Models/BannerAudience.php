<?php

namespace Modules\Banners\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerAudience extends Model
{
    protected $fillable = ['provider', 'audience_type', 'audience_id', 'audience_key'];

    public function banner(): BelongsTo { return $this->belongsTo(Banner::class); }
}
