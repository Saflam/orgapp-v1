<?php

namespace Modules\Member\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DependantRelationship extends Model
{
    protected $fillable = [
        'dependant_id',
        'related_dependant_id',
        'relationship_type',
        'started_at',
        'ended_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'date',
            'ended_at' => 'date',
            'metadata' => 'array',
        ];
    }

    public function dependant(): BelongsTo
    {
        return $this->belongsTo(MemberDependant::class, 'dependant_id');
    }

    public function relatedDependant(): BelongsTo
    {
        return $this->belongsTo(MemberDependant::class, 'related_dependant_id');
    }
}
