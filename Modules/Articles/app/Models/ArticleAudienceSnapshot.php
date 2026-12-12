<?php

namespace Modules\Articles\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleAudienceSnapshot extends Model
{
    public $timestamps = false;
    protected $fillable = ['article_id', 'user_id', 'matched_audiences', 'captured_at'];

    protected function casts(): array { return ['matched_audiences' => 'array', 'captured_at' => 'datetime']; }

    public function article(): BelongsTo { return $this->belongsTo(Article::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
