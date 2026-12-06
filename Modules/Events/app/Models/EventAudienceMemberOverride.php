<?php

namespace Modules\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Member\Models\Member;

class EventAudienceMemberOverride extends Model
{
    protected $fillable = ['organization_id', 'event_id', 'member_id', 'action', 'created_by'];
    public function member() { return $this->belongsTo(Member::class); }
}
