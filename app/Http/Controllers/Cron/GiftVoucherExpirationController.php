<?php

namespace App\Http\Controllers\Cron;

use App\Http\Controllers\Controller;
use App\Services\Voucher\GiftVoucherExpirationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class GiftVoucherExpirationController extends Controller
{
    public function __invoke(Request $request, GiftVoucherExpirationService $service): JsonResponse
    {
        if (app()->isProduction() && ! $request->isSecure()) {
            return $this->respond(['success' => false, 'message' => 'HTTPS is required.'], 403);
        }

        $expectedToken = (string) config('services.gift_vouchers.expiration_cron_token');

        // ?token= for cPanel cron URLs, like the other HTTP cron jobs' URL tokens; Bearer still works.
        if ($expectedToken === '' || ! $this->hasValidToken($request, $expectedToken)) {
            return $this->respond(['success' => false, 'message' => 'Unauthorized.'], 401);
        }

        try {
            $summary = $service->expire();
        } catch (Throwable) {
            // The service has already logged the details.
            return $this->respond(['success' => false, 'message' => 'Gift voucher expiration failed.'], 500);
        }

        if ($summary === null) {
            return $this->respond(['success' => false, 'message' => 'Gift voucher expiration is already running.'], 429);
        }

        return $this->respond([
            'success' => true,
            'message' => $summary['processed'] === 0
                ? 'No expired gift vouchers found.'
                : 'Gift voucher expiration completed successfully.',
            ...$summary,
        ]);
    }

    private function hasValidToken(Request $request, string $expectedToken): bool
    {
        foreach ([$request->query('token'), $request->bearerToken()] as $token) {
            // ?token[]= arrives as an array, which is never valid.
            if (is_string($token) && hash_equals($expectedToken, $token)) {
                return true;
            }
        }

        return false;
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);
    }
}
