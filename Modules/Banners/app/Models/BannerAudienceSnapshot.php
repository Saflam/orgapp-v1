<?php

namespace Modules\Banners\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerAudienceSnapshot extends Model
{
    public $timestamps = false;
    protected $fillable = ['banner_id', 'user_id', 'matched_audiences', 'captured_at'];

    protected function casts(): array { return ['matched_audiences' => 'array', 'captured_at' => 'datetime']; }

    public function banner(): BelongsTo { return $this->belongsTo(Banner::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
