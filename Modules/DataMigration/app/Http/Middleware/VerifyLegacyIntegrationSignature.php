<?php

namespace Modules\DataMigration\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyLegacyIntegrationSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKey = (string) config('datamigration.legacy_sync.integration_key', '');
        $secret = (string) config('datamigration.legacy_sync.secret', '');
        $providedKey = (string) $request->header('X-Integration-Key', '');
        $timestamp = (string) $request->header('X-Integration-Timestamp', '');
        $signature = (string) $request->header('X-Integration-Signature', '');

        if ($configuredKey === '' || $secret === '') {
            return response()->json(['success' => false, 'message' => 'Legacy integration is not configured.'], 503);
        }

        if ($providedKey === '' || ! hash_equals($configuredKey, $providedKey)
            || $timestamp === '' || ! ctype_digit($timestamp)
            || $signature === '') {
            return response()->json(['success' => false, 'message' => 'Invalid integration credentials.'], 401);
        }

        $tolerance = max(1, (int) config('datamigration.legacy_sync.timestamp_tolerance_seconds', 300));
        if (abs(now()->timestamp - (int) $timestamp) > $tolerance) {
            return response()->json(['success' => false, 'message' => 'Integration request has expired.'], 401);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        if (! hash_equals($expected, $signature)) {
            return response()->json(['success' => false, 'message' => 'Invalid integration signature.'], 401);
        }

        return $next($request);
    }
}
