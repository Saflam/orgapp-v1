<?php

namespace Modules\News\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsRevision extends Model
{
    protected $fillable = ['user_id', 'event', 'snapshot'];
    protected function casts(): array { return ['snapshot' => 'array']; }
    public function news(): BelongsTo { return $this->belongsTo(News::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
