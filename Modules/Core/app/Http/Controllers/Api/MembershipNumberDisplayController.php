<?php

namespace Modules\Core\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Core\Models\Organization;
use Modules\Core\Services\MembershipNumberDisplayService;

class MembershipNumberDisplayController
{
    public function update(
        Request $request,
        Organization $organization,
        MembershipNumberDisplayService $service,
    ): JsonResponse {
        $validated = $request->validate([
            'show_prefix' => ['required', 'boolean'],
        ]);

        $organization = $service->configure($organization, (bool) $validated['show_prefix']);

        return response()->json([
            'message' => 'Membership-number mode selected and permanently locked.',
            'settings' => [
                'show_prefix' => $service->showPrefix($organization),
                'locked' => $service->isLocked($organization),
                'locked_at' => data_get($organization->settings, MembershipNumberDisplayService::SETTING_KEY.'.locked_at'),
            ],
        ]);
    }
}
