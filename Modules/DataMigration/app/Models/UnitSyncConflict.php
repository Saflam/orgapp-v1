<?php

namespace Modules\DataMigration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Unit;

class UnitSyncConflict extends Model
{
    protected $table = 'unit_sync_conflicts';

    protected $fillable = [
        'organization_id', 'inbox_id', 'outbox_id', 'unit_id', 'source_system',
        'conflict_type', 'incoming_payload', 'current_payload', 'status',
        'resolution', 'resolution_notes', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'incoming_payload' => 'array',
            'current_payload' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function inbox(): BelongsTo
    {
        return $this->belongsTo(UnitSyncInbox::class, 'inbox_id');
    }

    public function outbox(): BelongsTo
    {
        return $this->belongsTo(UnitSyncOutbox::class, 'outbox_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
