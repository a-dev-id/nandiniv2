<?php

namespace App\Services\Voucher;

use App\Models\Voucher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GiftVoucherExpirationService
{
    public const LOCK = 'gift-voucher-expiration';

    /**
     * Deactivates Fixed Period voucher products whose booking expiry date has been reached.
     *
     * Issued vouchers, Standard Validity products and manually disabled products are never
     * touched. Running it again changes nothing.
     *
     * @return array{timezone: string, execution_date: string, processed: int, deactivated: int, execution_time_ms: int}|null
     *                                                                                                                        null when another run holds the lock.
     */
    public function expire(): ?array
    {
        $lock = Cache::lock(self::LOCK, 300);

        if (! $lock->get()) {
            return null;
        }

        $startedAt = hrtime(true);
        $today = FixedPeriodValidity::today();

        try {
            [$processed, $deactivated] = DB::transaction(function () use ($today): array {
                // `<=` also catches anything a missed run left behind.
                $expired = Voucher::query()
                    ->where('validity_type', Voucher::VALIDITY_FIXED_PERIOD)
                    ->whereDate('booking_expiry_date', '<=', $today);

                $processed = (clone $expired)->count();

                // One conditional update: a row disabled or edited meanwhile is left alone,
                // and only these three columns (plus updated_at) are written.
                $deactivated = (clone $expired)
                    ->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'auto_expired_at' => now(),
                        'deactivation_reason' => Voucher::DEACTIVATED_EXPIRED,
                    ]);

                return [$processed, $deactivated];
            });
        } catch (Throwable $exception) {
            Log::error('Gift voucher expiration failed.', [
                'execution_date' => $today,
                'execution_time_ms' => $this->elapsed($startedAt),
                'exception' => $exception,
            ]);

            throw $exception;
        } finally {
            $lock->release();
        }

        $summary = [
            'timezone' => FixedPeriodValidity::TIMEZONE,
            'execution_date' => $today,
            'processed' => $processed,
            'deactivated' => $deactivated,
            'execution_time_ms' => $this->elapsed($startedAt),
        ];

        // Every five minutes with nothing to do would only fill the log.
        if ($deactivated > 0) {
            Log::info('Gift voucher expiration completed.', $summary + ['executed_at' => now()->toIso8601String()]);
        }

        return $summary;
    }

    private function elapsed(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
