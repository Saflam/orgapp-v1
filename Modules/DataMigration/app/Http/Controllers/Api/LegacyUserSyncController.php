<?php

namespace Modules\DataMigration\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\DataMigration\Services\ReceiveLegacyUserSyncEvent;
use Modules\DataMigration\Services\ReceiveLegacyProfileSyncEvent;
use Throwable;

class LegacyUserSyncController extends Controller
{
    public function __invoke(
        Request $request,
        ReceiveLegacyUserSyncEvent $userReceiver,
        ReceiveLegacyProfileSyncEvent $profileReceiver,
    ): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'event_id' => ['required', 'uuid'],
            'organization_code' => ['required', 'string', 'max:64'],
            'source_system' => ['required', 'in:legacy'],
            'source_user_id' => ['required', 'string', 'max:64'],
            'operation' => ['required', 'in:created,updated'],
            'event_type' => ['sometimes', 'in:user,profile'],
            'user' => ['required', 'array'],
            'user.name' => ['required', 'string', 'max:255'],
            'user.email' => ['required_without:event_type', 'required_if:event_type,user', 'nullable', 'email', 'max:255'],
            'user.phone' => ['nullable', 'string', 'max:50'],
            'user.email_verified_at' => ['nullable', 'date'],
            'profile' => ['required_if:event_type,profile', 'array'],
            'profile.gender' => ['sometimes', 'nullable', 'string', 'max:50'],
            'profile.blood_group' => ['sometimes', 'nullable', 'string', 'max:20'],
            'profile.date_of_birth' => ['sometimes', 'nullable', 'date'],
            'profile.whatsapp' => ['sometimes', 'nullable', 'string', 'max:50'],
            'profile.whatsapp_calling_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'profile.home_contact' => ['sometimes', 'nullable', 'string', 'max:50'],
            'profile.profession' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profile.company' => ['sometimes', 'nullable', 'string', 'max:255'],
            'profile.company_address' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $validated = $validator->validated();
            $result = ($validated['event_type'] ?? 'user') === 'profile'
                ? $profileReceiver->handle($validated)
                : $userReceiver->handle($validated);

            return response()->json($result, 200);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => 'The legacy user conflicts with existing Saflivo data.',
                'errors' => $exception->errors(),
            ], 409);
        } catch (Throwable $exception) {
            report($exception);
            return response()->json([
                'success' => false,
                'message' => 'The legacy user event could not be processed.',
            ], 500);
        }
    }
}
