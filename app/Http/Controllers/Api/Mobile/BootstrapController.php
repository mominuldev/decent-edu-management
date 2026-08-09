<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Academic\AcademicYear;
use App\Models\Payments\PaymentGatewayConfig;
use App\Models\Portal\PortalAccount;
use App\Support\ApiResponse;
use App\Support\AuthPayload;
use App\Support\BranchContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything a client needs before it can render its first screen, in one round
 * trip: who you are, which branches you may enter, what you may do, the current
 * academic year, and which optional features this branch actually has switched
 * on — so a client can hide a Pay button rather than discovering at tap time
 * that no gateway is configured.
 */
class BootstrapController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $branchId = app(BranchContext::class)->id();
        $user = $request->user();

        return ApiResponse::success([
            ...AuthPayload::for($user, $request),
            'academic_year' => $this->currentYear($branchId),
            'features' => $this->features($branchId, $user->id),
            'server_time' => now()->toIso8601String(),
            'api_version' => 'v1',
        ], 'Bootstrap retrieved.');
    }

    private function currentYear(?int $branchId): ?array
    {
        if ($branchId === null) {
            return null;
        }

        $year = AcademicYear::where('is_current', true)->first();

        return $year ? ['id' => $year->id, 'name' => $year->name] : null;
    }

    /** @return array<string, mixed> */
    private function features(?int $branchId, int $userId): array
    {
        if ($branchId === null) {
            return [];
        }

        return [
            // Which gateways this branch can actually charge through today.
            'online_payment' => PaymentGatewayConfig::query()
                ->where('is_enabled', true)
                ->orderBy('provider')
                ->pluck('provider')
                ->all(),
            // Present for guardian logins; absent for staff.
            'portal' => PortalAccount::where('user_id', $userId)->where('status', true)->exists(),
            'assistant' => filled(config('ai.key')),
            'sms' => filled(config('sms.unit_cost')),
        ];
    }
}
