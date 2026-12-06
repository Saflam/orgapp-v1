<?php

namespace Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\Organization;

class EventAudienceSelection extends Model
{
    protected $fillable = ['organization_id', 'event_id', 'audience_type', 'selection_id', 'configuration'];

    protected function casts(): array
    {
        return ['configuration' => 'array'];
    }

    public function event(): BelongsTo { return $this->belongsTo(Event::class); }
    public function organization(): BelongsTo { return $this->belongsTo(Organization::class); }
}
