<?php

namespace App\Console\Commands;

use App\Services\Voucher\GiftVoucherExpirationService;
use Illuminate\Console\Command;

/**
 * Not on the scheduler on purpose: production runs it from the HTTP cron
 * (see docs/gift-voucher-fixed-period.md).
 */
class ExpireGiftVouchersCommand extends Command
{
    protected $signature = 'gift-vouchers:expire';

    protected $description = 'Deactivate Fixed Period gift vouchers whose booking expiry date has been reached.';

    public function handle(GiftVoucherExpirationService $service): int
    {
        $summary = $service->expire();

        if ($summary === null) {
            $this->warn('Gift voucher expiration is already running.');

            return self::SUCCESS;
        }

        $this->info("Execution date ({$summary['timezone']}): {$summary['execution_date']}");
        $this->info("Expired gift vouchers found: {$summary['processed']}");
        $this->info("Gift vouchers deactivated: {$summary['deactivated']}");

        return self::SUCCESS;
    }
}
