<?php

namespace App\Services\Voucher;

use App\Models\IssuedVoucher;
use App\Models\VoucherRedemption;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class VoucherRedemptionService
{
    public function __construct(private readonly VoucherEmailService $emails)
    {
    }

    public function redeem(IssuedVoucher $issuedVoucher, array $data, $user = null): VoucherRedemption
    {
        $redemption = DB::transaction(function () use ($issuedVoucher, $data, $user): VoucherRedemption {
            $voucher = IssuedVoucher::query()->lockForUpdate()->findOrFail($issuedVoucher->id);

            if (! in_array($voucher->status, ['active', 'partially_redeemed'], true)) {
                throw new InvalidArgumentException('Voucher is not redeemable.');
            }

            $period = FixedPeriodValidity::fromIssued($voucher);

            if ($period) {
                // Whole Bali calendar days, and the last day of the stay period still counts.
                $today = FixedPeriodValidity::today();

                if ($today < $period->stayStart) {
                    throw new InvalidArgumentException('Voucher is not valid yet.');
                }

                if ($today > $period->stayEnd) {
                    throw new InvalidArgumentException('Voucher has expired.');
                }

                if ($error = $period->stayError($data['check_in_date'] ?? null, $data['check_out_date'] ?? null)) {
                    throw new InvalidArgumentException($error);
                }
            } elseif ($voucher->valid_from && $voucher->valid_from->isFuture()) {
                throw new InvalidArgumentException('Voucher is not valid yet.');
            } elseif ($voucher->expires_at && $voucher->expires_at->toDateString() < now()->toDateString()) {
                // The expiry date itself still counts, as in scopeValid() and the admin button.
                throw new InvalidArgumentException('Voucher has expired.');
            }

            $allowPartial = (bool) data_get($voucher->orderItem?->voucher_snapshot, 'allow_partial_redemption', false);
            $balanceBefore = (int) ($voucher->remaining_value ?? 0);
            $amount = $allowPartial ? (int) ($data['amount'] ?? $balanceBefore) : $balanceBefore;
            $balanceAfter = max(0, $balanceBefore - $amount);

            if ($amount <= 0 || $amount > $balanceBefore) {
                throw new InvalidArgumentException('Invalid redemption amount.');
            }

            $redemption = $voucher->redemptions()->create([
                'redeemed_by_user_id' => $user?->id,
                'redemption_location' => $data['redemption_location'] ?? null,
                'department' => $data['department'] ?? null,
                'reference_number' => $data['reference_number'] ?? null,
                'check_in_date' => $data['check_in_date'] ?? null,
                'check_out_date' => $data['check_out_date'] ?? null,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'notes' => $data['notes'] ?? null,
                'redeemed_at' => now(),
            ]);

            $voucher->forceFill([
                'remaining_value' => $balanceAfter,
                'status' => $balanceAfter > 0 ? 'partially_redeemed' : 'redeemed',
                'redeemed_at' => $balanceAfter > 0 ? null : now(),
            ])->save();

            return $redemption;
        });

        $this->emails->sendRedeemed($redemption);

        return $redemption;
    }
}
