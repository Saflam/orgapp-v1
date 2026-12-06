<?php

namespace Modules\Events\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Models\Event;
use Modules\Events\Models\EventAudienceMemberOverride;
use Modules\Events\Models\EventAudienceSelection;
use Modules\Member\Models\Member;

class EventAudienceService
{
    public const TYPES = [
        'all_members', 'specific_unit', 'central_committee', 'all_unit_committees',
        'specific_unit_committee', 'all_committees', 'specific_designation',
    ];

    public function committeeEnabled(Organization $organization): bool
    {
        return DB::table('organization_modules')->where('organization_id', $organization->id)
            ->whereRaw('LOWER(module) = ?', ['committee'])->where('is_enabled', true)->exists();
    }

    public function save(Organization $organization, Event $event, array $selections, array $includeIds, array $excludeIds, int $userId): void
    {
        $this->assertEvent($organization, $event);
        $hasCommitteeSelection = collect($selections)->contains(fn (array $item): bool => str_contains($item['audience_type'], 'committee') || $item['audience_type'] === 'specific_designation');
        if ($hasCommitteeSelection && ! $this->committeeEnabled($organization)) {
            throw ValidationException::withMessages(['audience' => 'Committee audience options require the Committee module to be enabled for this organization.']);
        }

        foreach ($selections as $item) {
            $this->validateSelection($organization, $event, $item['audience_type'], $item['selection_id'] ?? null);
        }
        foreach (array_merge($includeIds, $excludeIds) as $memberId) {
            $memberQuery = Member::query()->where('organization_id', $organization->id)->whereKey($memberId);
            if ($event->scope->value === 'unit') $memberQuery->where('unit_id', $event->unit_id);
            $exists = $memberQuery->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['members' => "Member {$memberId} does not belong to this organization."]);
            }
        }

        DB::transaction(function () use ($organization, $event, $selections, $includeIds, $excludeIds, $userId): void {
            EventAudienceSelection::query()->where('organization_id', $organization->id)->where('event_id', $event->id)->delete();
            foreach ($selections as $selection) {
                EventAudienceSelection::query()->create([
                    'organization_id' => $organization->id,
                    'event_id' => $event->id,
                    'audience_type' => $selection['audience_type'],
                    'selection_id' => $selection['selection_id'] ?? null,
                    'configuration' => $selection['configuration'] ?? null,
                ]);
            }
            EventAudienceMemberOverride::query()->where('organization_id', $organization->id)->where('event_id', $event->id)->delete();
            foreach (array_unique($includeIds) as $memberId) {
                EventAudienceMemberOverride::query()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'member_id' => $memberId, 'action' => 'include', 'created_by' => $userId]);
            }
            foreach (array_unique($excludeIds) as $memberId) {
                if (in_array($memberId, $includeIds, true)) {
                    throw ValidationException::withMessages(['members' => 'A member cannot be both included and excluded.']);
                }
                EventAudienceMemberOverride::query()->create(['organization_id' => $organization->id, 'event_id' => $event->id, 'member_id' => $memberId, 'action' => 'exclude', 'created_by' => $userId]);
            }
        });
    }

    public function eligibleMembers(Organization $organization, Event $event): Builder
    {
        $this->assertEvent($organization, $event);
        $eligibleIds = collect();
        $selections = EventAudienceSelection::query()->where('organization_id', $organization->id)->where('event_id', $event->id)->get();

        foreach ($selections as $selection) {
            if (! $this->committeeEnabled($organization) && (str_contains($selection->audience_type, 'committee') || $selection->audience_type === 'specific_designation')) continue;
            if ($event->scope->value === 'unit' && ! in_array($selection->audience_type, ['specific_unit', 'specific_unit_committee'], true)) continue;
            $base = Member::query()->where('members.organization_id', $organization->id);
            switch ($selection->audience_type) {
                case 'all_members':
                    break;
                case 'specific_unit':
                    $base->where('members.unit_id', $selection->selection_id);
                    break;
                case 'central_committee':
                    $base = $this->committeeMembers($organization, $base)->whereNull('committees.unit_id');
                    break;
                case 'all_unit_committees':
                    $base = $this->committeeMembers($organization, $base)->whereNotNull('committees.unit_id');
                    break;
                case 'specific_unit_committee':
                    $base = $this->committeeMembers($organization, $base)->where('committees.id', $selection->selection_id)->whereNotNull('committees.unit_id');
                    break;
                case 'all_committees':
                    $base = $this->committeeMembers($organization, $base);
                    break;
                case 'specific_designation':
                    $base = $this->committeeMembers($organization, $base)->where('committee_memberships.designation_id', $selection->selection_id);
                    break;
            }
            $eligibleIds = $eligibleIds->merge($base->distinct()->pluck('members.id'));
        }

        $includeIds = EventAudienceMemberOverride::query()->where('organization_id', $organization->id)->where('event_id', $event->id)->where('action', 'include')->pluck('member_id');
        $excludeIds = EventAudienceMemberOverride::query()->where('organization_id', $organization->id)->where('event_id', $event->id)->where('action', 'exclude')->pluck('member_id');
        $eligibleIds = $eligibleIds->merge($includeIds)->unique()->diff($excludeIds)->values();

        return Member::query()->where('organization_id', $organization->id)->whereIn('id', $eligibleIds);
    }

    private function committeeMembers(Organization $organization, Builder $members): Builder
    {
        if (! $this->committeeEnabled($organization)) {
            throw ValidationException::withMessages(['audience' => 'The Committee module is not enabled for this organization.']);
        }

        return $members->join('committee_memberships', 'committee_memberships.member_id', '=', 'members.id')
            ->join('committee_terms', 'committee_terms.id', '=', 'committee_memberships.committee_term_id')
            ->join('committees', 'committees.id', '=', 'committee_terms.committee_id')
            ->where('committees.organization_id', $organization->id)
            ->where('committees.status', 'active')
            ->where('committee_terms.status', 'active')
            ->where('committee_memberships.status', 'active')
            ->whereDate('committee_terms.start_date', '<=', today())
            ->whereDate('committee_terms.end_date', '>=', today())
            ->where(function ($q): void { $q->whereNull('committee_memberships.start_date')->orWhereDate('committee_memberships.start_date', '<=', today()); })
            ->where(function ($q): void { $q->whereNull('committee_memberships.end_date')->orWhereDate('committee_memberships.end_date', '>=', today()); });
    }

    private function validateSelection(Organization $organization, Event $event, string $type, ?int $id): void
    {
        if (! in_array($type, self::TYPES, true)) {
            throw ValidationException::withMessages(['audience' => 'Unsupported audience type.']);
        }
        if ($event->scope->value === 'unit' && ! in_array($type, ['specific_unit', 'specific_unit_committee'], true)) {
            throw ValidationException::withMessages(['audience' => 'Unit-scoped events can target only their own unit or a committee within that unit.']);
        }
        if ($event->scope->value === 'unit' && $type === 'specific_unit' && (int) $id !== (int) $event->unit_id) {
            throw ValidationException::withMessages(['selection_id' => 'A unit-scoped event can target only its own unit.']);
        }
        if (in_array($type, ['specific_unit', 'specific_unit_committee', 'specific_designation'], true) && ! $id) {
            throw ValidationException::withMessages(['selection_id' => 'A selection ID is required for this audience type.']);
        }
        if ($type === 'specific_unit' && ! DB::table('units')->where('organization_id', $organization->id)->where('id', $id)->exists()) {
            throw ValidationException::withMessages(['selection_id' => 'The selected unit does not belong to this organization.']);
        }
        if ($type === 'specific_unit_committee' && ! DB::table('committees')->where('organization_id', $organization->id)->where('id', $id)->whereNotNull('unit_id')->when($event->scope->value === 'unit', fn ($q) => $q->where('unit_id', $event->unit_id))->exists()) {
            throw ValidationException::withMessages(['selection_id' => 'The selected unit committee is invalid.']);
        }
        if ($type === 'specific_designation' && ! DB::table('designations')->where('organization_id', $organization->id)->where('id', $id)->exists()) {
            throw ValidationException::withMessages(['selection_id' => 'The selected designation is invalid.']);
        }
    }

    private function assertEvent(Organization $organization, Event $event): void
    {
        if ((int) $event->organization_id !== (int) $organization->id) {
            abort(404);
        }
    }
}
