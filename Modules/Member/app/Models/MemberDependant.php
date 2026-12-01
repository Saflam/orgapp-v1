<?php

namespace Modules\Member\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Models\Organization;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MemberDependant extends Model implements HasMedia
{
    use InteractsWithMedia;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('profile-photo')
            ->singleFile()
            ->useDisk('public');
    }

    protected $fillable = [
        'organization_id',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'gender',
        'metadata',
        'converted_member_id',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'metadata' => 'array',
            'converted_at' => 'date',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function convertedMember(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'converted_member_id');
    }

    public function identifications(): HasMany
    {
        return $this->hasMany(MemberDependantIdentification::class, 'dependant_id');
    }

    public function relationships(): HasMany
    {
        return $this->hasMany(MemberDependantRelationship::class, 'dependant_id');
    }

    /**
     * Dependant-to-dependant links where this dependant is the canonical
     * first endpoint (the importer stores the lower ID first).
     */
    public function dependantRelationships(): HasMany
    {
        return $this->hasMany(DependantRelationship::class, 'dependant_id');
    }

    /**
     * Dependant-to-dependant links where this dependant is the second endpoint.
     */
    public function relatedDependantRelationships(): HasMany
    {
        return $this->hasMany(DependantRelationship::class, 'related_dependant_id');
    }

    public function relatedDependants(): BelongsToMany
    {
        return $this->belongsToMany(
            MemberDependant::class,
            'dependant_relationships',
            'dependant_id',
            'related_dependant_id'
        )->withPivot([
            'relationship_type',
            'started_at',
            'ended_at',
            'metadata',
        ]);
    }

    public function relatedFromDependants(): BelongsToMany
    {
        return $this->belongsToMany(
            MemberDependant::class,
            'dependant_relationships',
            'related_dependant_id',
            'dependant_id'
        )->withPivot([
            'relationship_type',
            'started_at',
            'ended_at',
            'metadata',
        ]);
    }
}
