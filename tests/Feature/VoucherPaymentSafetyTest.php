<?php

namespace Tests\Feature;

use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Models\VoucherPaymentEvent;
use App\Services\Voucher\VoucherRedemptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\CreatesFixedPeriodVouchers;
use Tests\TestCase;

class VoucherPaymentSafetyTest extends TestCase
{
    use CreatesFixedPeriodVouchers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpVoucherSite();
        config([
            'services.flywire.shared_secret' => 'secret',
            'services.flywire.issue_on_statuses' => 'guaranteed',
        ]);
    }

    public function test_the_full_amount_in_subunits_issues_the_voucher(): void
    {
        $order = $this->order();

        $this->notify($order, 'guaranteed', ['amount_to' => '100000000', 'currency_to' => 'IDR'])->assertOk();

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseCount('issued_vouchers', 1);
    }

    public function test_an_underpayment_is_held_for_review_and_not_issued(): void
    {
        $order = $this->order();

        // IDR 1,000 sent for an IDR 1,000,000 order.
        $this->notify($order, 'guaranteed', ['amount_to' => '100000', 'currency_to' => 'IDR'])->assertOk();

        $order->refresh();
        $this->assertSame('processing', $order->payment_status);
        $this->assertSame('100000', $order->metadata['payment_review']['received_subunits']);
        $this->assertDatabaseCount('issued_vouchers', 0);
        $this->assertDatabaseCount('voucher_payment_events', 1);

        $this->withSession(['voucher.order_access.'.$order->order_number => 'access-token'])
            ->get('http://voucher.nandinibali.test/payment/start/'.$order->order_number)
            ->assertRedirectContains('/thank-you');
    }

    public function test_the_wrong_currency_is_held_even_when_the_number_is_large(): void
    {
        $order = $this->order();

        $this->notify($order, 'guaranteed', ['amount_to' => '999999999', 'currency_to' => 'VND'])->assertOk();

        $this->assertDatabaseCount('issued_vouchers', 0);
    }

    public function test_a_notification_without_references_cannot_pay_an_unrelated_order(): void
    {
        $order = $this->order();

        $this->send(['event_type' => 'guaranteed', 'data' => ['external_reference' => 'NOT-OURS']])->assertOk();
        $this->send(['event_type' => 'guaranteed', 'data' => []])->assertOk();

        $this->assertSame('payment_session_created', $order->fresh()->payment_status);
        $this->assertDatabaseCount('issued_vouchers', 0);
        $this->assertSame(2, VoucherPaymentEvent::query()->where('processing_error', 'No matching voucher order.')->count());
    }

    public function test_later_and_out_of_order_statuses_do_not_undo_a_paid_order(): void
    {
        $order = $this->order();
        $this->notify($order, 'guaranteed')->assertOk();

        foreach (['delivered', 'initiated', 'processed'] as $status) {
            $this->notify($order, $status)->assertOk();
            $this->assertSame('paid', $order->fresh()->payment_status, $status);
        }

        $this->assertSame('delivered', $order->fresh()->flywire_status);
        $this->assertDatabaseCount('issued_vouchers', 1);
    }

    public function test_another_payment_id_cannot_change_a_paid_order_and_is_flagged_when_successful(): void
    {
        $order = $this->order();
        $this->notify($order, 'guaranteed')->assertOk();

        $this->notify($order, 'cancelled', paymentId: 'PAY-ABANDONED')->assertOk();
        $this->assertSame('paid', $order->fresh()->payment_status);

        $this->notify($order, 'guaranteed', paymentId: 'PAY-SECOND')->assertOk();

        $order->refresh();
        $this->assertSame('PAY-1', $order->flywire_payment_id);
        $this->assertSame(['PAY-SECOND'], $order->metadata['additional_payment_ids']);
        $this->assertDatabaseCount('issued_vouchers', 1);
    }

    public function test_a_guest_order_is_not_visible_without_its_token(): void
    {
        $order = $this->order();
        $url = 'http://voucher.nandinibali.test/order/'.$order->order_number;

        $this->get($url)->assertForbidden();
        $this->get($url.'?token=wrong')->assertForbidden();
        $this->get($url.'?token=access-token')->assertOk();
    }

    public function test_a_standard_voucher_can_be_redeemed_on_its_expiry_date_but_not_after(): void
    {
        $issued = $this->issue(Voucher::factory()->create());

        $this->travelTo($issued->expires_at->copy()->addDay()->setTime(9, 0));

        try {
            app(VoucherRedemptionService::class)->redeem($issued, []);
            $this->fail('Redeemed after expiry.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Voucher has expired.', $exception->getMessage());
        }

        $this->travelTo($issued->expires_at->copy()->setTime(23, 59));
        app(VoucherRedemptionService::class)->redeem($issued, []);

        $this->assertSame('redeemed', $issued->fresh()->status);
    }

    private function order(): VoucherOrder
    {
        return $this->pendingOrder(Voucher::factory()->create());
    }

    private function notify(VoucherOrder $order, string $status, array $data = [], string $paymentId = 'PAY-1')
    {
        return $this->send([
            'event_type' => $status,
            'data' => ['payment_id' => $paymentId, 'external_reference' => $order->order_number] + $data,
        ]);
    }

    private function send(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call('POST', '/api/flywire/notifications', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FLYWIRE_DIGEST' => base64_encode(hash_hmac('sha256', $body, 'secret', true)),
        ], $body);
    }
}
