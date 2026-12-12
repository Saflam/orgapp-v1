<?php

namespace Modules\News\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsAudienceSnapshot extends Model
{
    public $timestamps = false;
    protected $fillable = ['news_id', 'user_id', 'matched_audiences', 'captured_at'];

    protected function casts(): array { return ['matched_audiences' => 'array', 'captured_at' => 'datetime']; }

    public function news(): BelongsTo { return $this->belongsTo(News::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
