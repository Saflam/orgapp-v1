<?php

namespace Modules\Banners\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerRevision extends Model
{
    protected $fillable = ['user_id', 'event', 'snapshot'];
    protected function casts(): array { return ['snapshot' => 'array']; }
    public function banner(): BelongsTo { return $this->belongsTo(Banner::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
