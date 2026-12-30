<?php

namespace Tests\Concerns;

use App\Models\IssuedVoucher;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Services\Voucher\VoucherIssuer;
use Carbon\CarbonImmutable;

trait CreatesFixedPeriodVouchers
{
    protected function setUpVoucherSite(): void
    {
        config([
            'domains.voucher' => 'voucher.nandinibali.test',
            'features.disable_voucher_feature' => false,
            'services.flywire.enabled' => false,
            'services.email_relay.url' => null,
        ]);
    }

    /** Moves the clock to a Bali wall-clock time. */
    protected function atBali(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time, 'Asia/Makassar'));
    }

    protected function fixedPeriodAttributes(array $overrides = []): array
    {
        return array_merge([
            'validity_type' => Voucher::VALIDITY_FIXED_PERIOD,
            'booking_start_date' => '2027-01-01',
            'booking_expiry_date' => '2027-03-29',
            'stay_start_date' => '2027-01-01',
            'stay_end_date' => '2027-03-31',
            'minimum_stay_nights' => 3,
        ], $overrides);
    }

    protected function promo(array $overrides = []): Voucher
    {
        return Voucher::factory()->create($this->fixedPeriodAttributes(array_merge([
            'title' => 'Ultimate Getaway Gift',
        ], $overrides)));
    }

    protected function cartData(array $overrides = []): array
    {
        return array_merge([
            'quantity' => 1,
            'purchase_for' => 'self',
            'recipient_name' => 'Recipient',
            'recipient_email' => 'recipient@example.com',
            'delivery_method' => 'email',
        ], $overrides);
    }

    protected function pendingOrder(Voucher $voucher): VoucherOrder
    {
        $order = VoucherOrder::query()->create([
            'order_number' => 'NDN-VCH-'.fake()->unique()->numerify('########'),
            'access_token_hash' => hash('sha256', 'access-token'),
            'purchaser_first_name' => 'Test',
            'purchaser_last_name' => 'Guest',
            'purchaser_email' => 'guest@example.com',
            'billing_country_code' => 'ID',
            'currency' => 'IDR',
            'subtotal' => 1000000,
            'total_amount' => 1000000,
            'payment_status' => 'payment_session_created',
            'order_status' => 'pending_payment',
        ]);

        $order->items()->create([
            'voucher_id' => $voucher->id,
            'voucher_title' => $voucher->title,
            'voucher_type' => $voucher->voucher_type,
            'quantity' => 1,
            'unit_price' => 1000000,
            'line_total' => 1000000,
            'currency' => 'IDR',
            'recipient_name' => 'Recipient',
            'recipient_email' => 'guest@example.com',
            'voucher_snapshot' => array_merge(
                ['validity_type' => $voucher->validity_type, 'validity_days' => $voucher->validity_days],
                $voucher->fixedPeriod()?->toArray() ?? [],
            ),
        ]);

        return $order;
    }

    protected function issue(Voucher $voucher): IssuedVoucher
    {
        $order = $this->pendingOrder($voucher);
        app(VoucherIssuer::class)->issueForOrder($order);

        return $order->issuedVouchers()->with('orderItem.order')->firstOrFail();
    }
}
