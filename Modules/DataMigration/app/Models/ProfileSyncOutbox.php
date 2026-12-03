<?php

namespace Modules\DataMigration\Models;

use Illuminate\Database\Eloquent\Model;

class ProfileSyncOutbox extends Model
{
    protected $table = 'profile_sync_outbox';

    protected $fillable = [
        'event_id', 'organization_id', 'entity_type', 'entity_id',
        'destination_system', 'payload', 'status', 'attempts',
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
}
