<?php

namespace Modules\DataMigration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\Organization;

class UnitSyncInbox extends Model
{
    protected $table = 'unit_sync_inbox';

    protected $fillable = [
        'organization_id', 'source_system', 'event_id', 'entity_type',
        'source_entity_id', 'operation', 'payload', 'status', 'received_at',
        'processed_at', 'processing_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
