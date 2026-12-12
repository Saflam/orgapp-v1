<?php

namespace Modules\Articles\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleRevision extends Model
{
    protected $fillable = ['user_id', 'event', 'snapshot'];
    protected function casts(): array { return ['snapshot' => 'array']; }
    public function article(): BelongsTo { return $this->belongsTo(Article::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
