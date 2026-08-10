<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Mobile\DeviceToken;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Push registrations. This records where a notification could be delivered;
 * nothing in this codebase sends one yet, and deliberately so — the plan asks
 * for registration only (docs/13 W13).
 */
class DeviceTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:512'],
            'platform' => ['required', Rule::in(['ios', 'android', 'web'])],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        // Re-registering the same install updates its row. A device that changed
        // hands must not keep delivering the previous owner's notices, so the
        // owner is overwritten rather than matched on.
        $device = DeviceToken::updateOrCreate(
            ['token_hash' => DeviceToken::hash($data['token'])],
            [
                'owner_type' => $request->user()->getMorphClass(),
                'owner_id' => $request->user()->getKey(),
                'token' => $data['token'],
                'platform' => $data['platform'],
                'device_name' => $data['device_name'] ?? null,
                'last_seen_at' => now(),
            ],
        );

        return ApiResponse::success([
            'id' => $device->id,
            'platform' => $device->platform,
            'device_name' => $device->device_name,
        ], 'Device registered.', status: 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:512']]);

        DeviceToken::whereMorphedTo('owner', $request->user())
            ->where('token_hash', DeviceToken::hash($data['token']))
            ->delete();

        return ApiResponse::success(null, 'Device unregistered.');
    }

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(
            DeviceToken::whereMorphedTo('owner', $request->user())->orderByDesc('last_seen_at')->get()
                ->map(fn (DeviceToken $d) => [
                    'id' => $d->id,
                    'platform' => $d->platform,
                    'device_name' => $d->device_name,
                    'last_seen_at' => $d->last_seen_at?->toIso8601String(),
                ]),
            'Devices retrieved.',
        );
    }
}
