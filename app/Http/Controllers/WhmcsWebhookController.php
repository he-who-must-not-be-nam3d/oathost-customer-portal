<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\WhmcsEventCatalog;
use App\Jobs\ProcessWhmcsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhmcsWebhookController extends Controller
{
    private const MAX_BODY_BYTES = 8192;

    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('whmcs.hook_secret', '');

        if ($secret === '') {
            return response()->json(['error' => 'Webhook integration is not configured.'], 503);
        }

        if (! $request->isJson()) {
            return response()->json(['error' => 'Expected an application/json payload.'], 415);
        }

        $body = $request->getContent();

        if ($body === '' || strlen($body) > self::MAX_BODY_BYTES) {
            return response()->json(['error' => 'Invalid webhook payload size.'], 413);
        }

        $timestamp = (string) $request->header('X-Oathost-Timestamp', '');
        $signature = strtolower(trim((string) $request->header('X-Oathost-Signature', '')));
        $tolerance = max(30, (int) config('whmcs.hook_time_tolerance_seconds', 300));

        if (! ctype_digit($timestamp) || abs(now()->timestamp - (int) $timestamp) > $tolerance || ! preg_match('/^[a-f0-9]{64}$/', $signature)) {
            return response()->json(['error' => 'Webhook authentication failed.'], 401);
        }

        $expectedSignature = hash_hmac('sha256', $timestamp."\n".$body, $secret);

        if (! hash_equals($expectedSignature, $signature)) {
            return response()->json(['error' => 'Webhook authentication failed.'], 401);
        }

        try {
            $payload = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return response()->json(['error' => 'Invalid JSON payload.'], 400);
        }

        if (! is_array($payload)) {
            return response()->json(['error' => 'Invalid JSON payload.'], 400);
        }

        $allowedKeys = ['event_id', 'event', 'client_id', 'resource_type', 'resource_id', 'event_ref', 'occurred_at'];

        if (array_diff(array_keys($payload), $allowedKeys) !== []) {
            return response()->json(['error' => 'Unsupported payload fields.'], 422);
        }

        $eventId = $payload['event_id'] ?? null;
        $event = $payload['event'] ?? null;
        $resourceId = $payload['resource_id'] ?? null;
        $resourceType = is_string($event) ? WhmcsEventCatalog::resourceType($event) : null;

        if (
            ! is_string($eventId)
            || ! preg_match('/^[a-f0-9]{64}$/', $eventId)
            || ! is_string($event)
            || $resourceType === null
            || ($payload['resource_type'] ?? null) !== $resourceType
            || ! is_string($resourceId)
            || $resourceId === ''
            || strlen($resourceId) > 191
            || ! preg_match('/^[A-Za-z0-9._-]+$/', $resourceId)
        ) {
            return response()->json(['error' => 'Invalid or unsupported webhook event.'], 422);
        }

        if (in_array($resourceType, ['client', 'service', 'domain', 'invoice', 'transaction', 'order', 'ticket', 'product', 'announcement'], true)
            && ! ctype_digit($resourceId)) {
            return response()->json(['error' => 'Invalid webhook resource ID.'], 422);
        }

        if ($resourceType === 'tld' && ! preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)*$/i', ltrim($resourceId, '.'))) {
            return response()->json(['error' => 'Invalid webhook TLD.'], 422);
        }

        $eventReference = $payload['event_ref'] ?? null;

        if ($eventReference !== null && (! is_string($eventReference) || $eventReference === '' || strlen($eventReference) > 191 || ! preg_match('/^[A-Za-z0-9._-]+$/', $eventReference))) {
            return response()->json(['error' => 'Invalid webhook event reference.'], 422);
        }

        $clientId = $payload['client_id'] ?? null;

        if (WhmcsEventCatalog::isGlobal($event)) {
            if (isset($payload['client_id']) && $payload['client_id'] !== null) {
                return response()->json(['error' => 'Global events cannot contain a customer ID.'], 422);
            }

            $clientId = null;
        } elseif (! is_numeric($clientId) || (int) $clientId <= 0) {
            return response()->json(['error' => 'A valid client ID is required for this event.'], 422);
        } else {
            $clientId = (int) $clientId;
        }

        if ($event === 'client.updated' && $resourceId !== (string) $clientId) {
            return response()->json(['error' => 'Invalid client event resource.'], 422);
        }

        try {
            if (isset($payload['occurred_at']) && (! is_string($payload['occurred_at']) || trim($payload['occurred_at']) === '')) {
                return response()->json(['error' => 'Invalid event time.'], 422);
            }

            $occurredAt = isset($payload['occurred_at'])
                ? CarbonImmutable::parse($payload['occurred_at'])
                : now()->toImmutable();
        } catch (Throwable) {
            return response()->json(['error' => 'Invalid event time.'], 422);
        }

        $now = now();
        $inserted = DB::table('whmcs_events')->insertOrIgnore([
            'event_id' => $eventId,
            'event' => $event,
            'client_id' => $clientId,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'event_ref' => $eventReference,
            'occurred_at' => $occurredAt,
            'status' => 'pending',
            'attempts' => 0,
            'queued_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $existingStatus = null;

        if ($inserted === 0) {
            $existingStatus = DB::table('whmcs_events')->where('event_id', $eventId)->value('status');

            if (in_array($existingStatus, ['processed', 'ignored'], true)) {
                return response()->json(['accepted' => true, 'duplicate' => true], 202);
            }

            DB::table('whmcs_events')
                ->where('event_id', $eventId)
                ->whereIn('status', ['pending', 'failed'])
                ->update(['queued_at' => $now, 'updated_at' => $now]);
        }

        try {
            ProcessWhmcsEvent::dispatch($eventId)->afterCommit();
        } catch (Throwable $exception) {
            Log::warning('WHMCS event job could not be dispatched.', [
                'event_id' => $eventId,
                'event' => $event,
                'exception' => $exception::class,
            ]);

            DB::table('whmcs_events')
                ->where('event_id', $eventId)
                ->where('status', 'pending')
                ->update(['queued_at' => null, 'updated_at' => now()]);

            return response()->json(['error' => 'Event accepted but queue dispatch failed. Retry with the same event ID.'], 503);
        }

        return response()->json([
            'accepted' => true,
            'duplicate' => $inserted === 0,
        ], 202);
    }
}
