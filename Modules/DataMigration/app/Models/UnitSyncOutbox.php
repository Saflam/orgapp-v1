<?php

namespace Modules\DataMigration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\Organization;

class UnitSyncOutbox extends Model
{
    protected $table = 'unit_sync_outbox';

    protected $fillable = [
        'organization_id', 'event_id', 'entity_type', 'entity_id', 'operation',
        'origin_system', 'destination_system', 'payload', 'status', 'attempts',
        'available_at', 'locked_at', 'sent_at', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'available_at' => 'datetime',
            'locked_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
