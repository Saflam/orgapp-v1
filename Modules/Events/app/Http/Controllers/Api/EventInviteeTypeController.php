<?php

namespace Modules\Events\Http\Controllers\Api;

use App\Support\Organization\CurrentOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Organization;
use Modules\Events\Models\EventInviteeType;

class EventInviteeTypeController extends Controller
{
    public function index(): JsonResponse
    {
        $organization = $this->organization();
        $types = EventInviteeType::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('organization_id')->orWhere('organization_id', $organization->id))
            ->orderBy('sort_order')->orderBy('name')->get();
        return response()->json(['data' => $types]);
    }

    public function store(Request $request): JsonResponse
    {
        $organization = $this->organization();
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $slug = Str::slug($data['name']);
        if ($slug === '' || EventInviteeType::query()->where('organization_id', $organization->id)->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['name' => 'An invitee type with this name already exists or is invalid.']);
        }
        $type = EventInviteeType::query()->create(['organization_id' => $organization->id, 'name' => trim($data['name']), 'slug' => $slug, 'is_system' => false, 'is_active' => true]);
        return response()->json(['data' => $type], 201);
    }

    public function update(Request $request, int $type): JsonResponse
    {
        $organization = $this->organization();
        $record = EventInviteeType::query()->where('organization_id', $organization->id)->where('is_system', false)->findOrFail($type);
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $slug = Str::slug($data['name']);
        if ($slug === '' || EventInviteeType::query()->where('organization_id', $organization->id)->where('slug', $slug)->where('id', '!=', $record->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'An invitee type with this name already exists or is invalid.']);
        }
        $record->update(['name' => trim($data['name']), 'slug' => $slug]);
        return response()->json(['data' => $record->refresh()]);
    }

    public function destroy(int $type): JsonResponse
    {
        $organization = $this->organization();
        $record = EventInviteeType::query()->where('organization_id', $organization->id)->where('is_system', false)->findOrFail($type);
        $record->update(['is_active' => false]);
        return response()->json(['data' => $record->refresh()]);
    }

    private function organization(): Organization
    {
        $organization = app(CurrentOrganization::class)->get();
        if (! $organization instanceof Organization) throw ValidationException::withMessages(['organization' => 'The selected organization is invalid.']);
        return $organization;
    }
}
