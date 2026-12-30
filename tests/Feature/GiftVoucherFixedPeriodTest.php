<?php

namespace Tests\Feature;

use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Services\Voucher\Cart\VoucherCartService;
use App\Services\Voucher\FixedPeriodValidity;
use App\Services\Voucher\VoucherCheckoutService;
use App\Services\Voucher\VoucherIssuer;
use App\Services\Voucher\VoucherPdfService;
use App\Services\Voucher\VoucherRedemptionService;
use App\Services\Voucher\VoucherTermsFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Concerns\CreatesFixedPeriodVouchers;
use Tests\TestCase;

class GiftVoucherFixedPeriodTest extends TestCase
{
    use CreatesFixedPeriodVouchers;
    use RefreshDatabase;

    private const SITE = 'http://voucher.nandinibali.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVoucherSite();
        $this->atBali('2027-02-01 10:00:00');
    }

    public static function boundaries(): array
    {
        return [
            'before booking start' => ['2026-12-31 23:59:59', false, 'upcoming'],
            'on booking start' => ['2027-01-01 00:00:00', true, 'active'],
            'one second before expiry' => ['2027-03-28 23:59:59', true, 'active'],
            'exactly at expiry' => ['2027-03-29 00:00:00', false, 'expired'],
            'after expiry' => ['2027-04-15 12:00:00', false, 'expired'],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_availability_follows_bali_time_without_any_cron_run(string $time, bool $available, string $status): void
    {
        $voucher = $this->promo();
        $this->atBali($time);

        $this->assertSame($available, $voucher->fresh()->isAvailableForPurchase());
        $this->assertSame($status, $voucher->fresh()->availabilityStatus());
        $this->assertSame($available, Voucher::query()->availableForPurchase()->whereKey($voucher->id)->exists());
        $this->assertTrue(Voucher::query()->withAvailabilityStatus($status)->whereKey($voucher->id)->exists());
        // The stored flag is only the cron's job.
        $this->assertTrue($voucher->fresh()->is_active);
    }

    public function test_boundaries_ignore_the_application_timezone(): void
    {
        $voucher = $this->promo();
        $previous = date_default_timezone_get();
        config(['app.timezone' => 'UTC']);
        date_default_timezone_set('UTC');

        try {
            // 16:00 UTC on the 28th is already 00:00 on the 29th in Bali.
            $this->travelTo('2027-03-28 15:59:59');
            $this->assertTrue($voucher->fresh()->isAvailableForPurchase());
            $this->travelTo('2027-03-28 16:00:00');
            $this->assertFalse($voucher->fresh()->isAvailableForPurchase());
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function test_sales_close_when_the_remaining_stay_period_cannot_hold_the_minimum_stay(): void
    {
        $voucher = $this->promo(['booking_expiry_date' => '2027-04-30']);

        $this->atBali('2027-03-28 12:00:00');
        $this->assertTrue($voucher->fresh()->isAvailableForPurchase());

        $this->atBali('2027-03-29 00:00:00');
        $this->assertFalse($voucher->fresh()->isAvailableForPurchase());
        $this->assertSame('28 March 2027', FixedPeriodValidity::format($voucher->fixedPeriod()->lastPurchaseDate()));
    }

    public function test_incomplete_configuration_and_manual_disable_are_never_sold(): void
    {
        $incomplete = $this->promo(['stay_end_date' => null]);
        $disabled = $this->promo(['is_active' => false]);

        foreach ([$incomplete, $disabled] as $voucher) {
            $this->assertFalse($voucher->isAvailableForPurchase());
            $this->assertFalse(Voucher::query()->availableForPurchase()->whereKey($voucher->id)->exists());
        }
    }

    public function test_listing_category_related_and_direct_url_hide_unavailable_vouchers(): void
    {
        $promo = $this->promo(['is_featured' => true]);
        $standard = Voucher::factory()->create(['title' => 'Evergreen Spa', 'voucher_category_id' => $promo->voucher_category_id]);

        $this->get(self::SITE.'/')->assertOk()
            ->assertSee('Ultimate Getaway Gift')
            ->assertSee('1 January 2027 – 28 March 2027')
            ->assertSee('1 January 2027 – 31 March 2027')
            ->assertSee('3 nights');
        $this->get(self::SITE.'/voucher/'.$promo->slug)->assertOk()
            ->assertSee('Booking Period')
            ->assertDontSee('12 months from the date of purchase');

        $this->atBali('2027-03-29 00:00:00');

        $this->get(self::SITE.'/')->assertOk()->assertDontSee('Ultimate Getaway Gift')->assertSee('Evergreen Spa');
        $this->get(self::SITE.'/category/'.$promo->category->slug)->assertOk()->assertDontSee('Ultimate Getaway Gift');
        $this->get(self::SITE.'/voucher/'.$standard->slug)->assertOk()->assertDontSee('Ultimate Getaway Gift');
        $this->get(self::SITE.'/voucher/'.$promo->slug)->assertNotFound();
    }

    public function test_standard_voucher_page_keeps_its_one_year_wording(): void
    {
        $voucher = Voucher::factory()->create();

        $this->get(self::SITE.'/voucher/'.$voucher->slug)->assertOk()
            ->assertSee('valid for 12 months from the date of purchase')
            ->assertDontSee('Booking Period');
    }

    public function test_expired_voucher_cannot_be_added_to_the_cart(): void
    {
        $voucher = $this->promo();
        $this->atBali('2027-03-29 00:00:00');

        $this->from(self::SITE.'/')
            ->post(self::SITE.'/cart/'.$voucher->slug, $this->cartData())
            ->assertSessionHasErrors('voucher');

        $this->assertCount(0, app(VoucherCartService::class)->lines());
    }

    public function test_existing_cart_drops_the_expired_voucher_and_says_so(): void
    {
        app(VoucherCartService::class)->add($this->promo(), $this->cartData());
        app(VoucherCartService::class)->add(Voucher::factory()->create(), $this->cartData());
        $this->atBali('2027-03-29 00:00:00');

        // Another page view refreshes the cart first; the notice must survive it.
        app(VoucherCartService::class)->countUnits();

        $this->get(self::SITE.'/checkout')->assertRedirect(self::SITE.'/cart');
        $this->get(self::SITE.'/cart')->assertOk()->assertSee('No longer available and removed from your cart: Ultimate Getaway Gift');
        $this->get(self::SITE.'/checkout')->assertOk();
    }

    public function test_checkout_submitted_after_expiry_creates_no_order(): void
    {
        app(VoucherCartService::class)->add($this->promo(), $this->cartData());
        app(VoucherCartService::class)->add(Voucher::factory()->create(), $this->cartData());
        $this->atBali('2027-03-29 00:00:00');

        try {
            app(VoucherCheckoutService::class)->createOrderAndPayment($this->purchaser());
            $this->fail('Checkout should have been refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Ultimate Getaway Gift', $exception->getMessage());
        }

        $this->assertSame(0, VoucherOrder::query()->count());
    }

    public function test_checkout_snapshots_the_validity_and_later_product_changes_do_not_move_it(): void
    {
        $voucher = $this->promo();
        app(VoucherCartService::class)->add($voucher, $this->cartData());

        $this->get(self::SITE.'/checkout')->assertOk()->assertSee('Minimum Stay');
        $order = app(VoucherCheckoutService::class)->createOrderAndPayment($this->purchaser());
        $this->assertSame('2027-03-31', $order->items->first()->voucher_snapshot['stay_end_date']);

        $voucher->update(['stay_end_date' => '2027-12-31', 'minimum_stay_nights' => 1]);
        app(VoucherIssuer::class)->issueForOrder($order);

        $issued = $order->issuedVouchers()->firstOrFail();
        $this->assertSame('2027-01-01', $issued->valid_from->toDateString());
        $this->assertSame('2027-03-31', $issued->expires_at->toDateString());
        $this->assertSame(3, $issued->metadata['validity']['minimum_stay_nights']);
    }

    public function test_standard_voucher_is_still_valid_for_one_year_from_purchase(): void
    {
        $issued = $this->issue(Voucher::factory()->create());

        $this->assertSame('2027-02-01', $issued->valid_from->toDateString());
        $this->assertSame('2028-02-01', $issued->expires_at->toDateString());
        $this->assertNull($issued->metadata['validity']);
    }

    public function test_payment_cannot_be_started_after_expiry(): void
    {
        config(['services.flywire.enabled' => true, 'services.flywire.integration' => 'checkout']);
        $order = $this->pendingOrder($this->promo());
        $session = ['voucher.order_access.'.$order->order_number => 'access-token'];

        $this->withSession($session)->get(self::SITE.'/payment/start/'.$order->order_number)
            ->assertOk()->assertViewIs('voucher.payment');

        $this->atBali('2027-03-29 00:00:00');

        $this->withSession($session)->get(self::SITE.'/payment/start/'.$order->order_number)
            ->assertRedirectContains('/thank-you');
        $this->assertSame('payment_session_created', $order->fresh()->payment_status);
    }

    public function test_delayed_payment_confirmation_still_issues_exactly_once_and_is_flagged(): void
    {
        Log::spy();
        $this->atBali('2027-03-28 23:58:00');
        $order = $this->pendingOrder($this->promo());

        $this->atBali('2027-03-29 00:10:00');
        app(VoucherIssuer::class)->issueForOrder($order);
        app(VoucherIssuer::class)->issueForOrder($order);

        $this->assertSame(1, $order->issuedVouchers()->count());
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertTrue($order->fresh()->metadata['confirmed_after_booking_closed']);
        $this->assertSame('2027-03-31', $order->issuedVouchers()->first()->expires_at->toDateString());
        Log::shouldHaveReceived('warning')
            ->withArgs(fn (string $message): bool => str_contains($message, 'after the booking period closed'))
            ->once();
    }

    public static function rejectedStays(): array
    {
        return [
            'no dates' => [null, null, 'required'],
            'check-in too early' => ['2026-12-31', '2027-01-03', 'on or after'],
            'check-out too late' => ['2027-03-29', '2027-04-01', 'on or before'],
            'too short' => ['2027-02-10', '2027-02-12', 'minimum stay'],
            'reversed' => ['2027-02-12', '2027-02-10', 'minimum stay'],
        ];
    }

    #[DataProvider('rejectedStays')]
    public function test_redemption_outside_the_stay_rules_is_refused(?string $checkIn, ?string $checkOut, string $message): void
    {
        $issued = $this->issue($this->promo());

        try {
            app(VoucherRedemptionService::class)->redeem($issued, ['check_in_date' => $checkIn, 'check_out_date' => $checkOut]);
            $this->fail('Redemption should have been refused.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }

        $this->assertSame('active', $issued->fresh()->status);
        $this->assertSame(0, $issued->redemptions()->count());
    }

    public function test_purchased_voucher_stays_redeemable_after_sales_close_up_to_the_last_stay_day(): void
    {
        $voucher = $this->promo();
        $issued = $this->issue($voucher);
        $this->atBali('2027-03-31 18:00:00');
        $this->artisan('gift-vouchers:expire')->assertSuccessful();
        $this->assertFalse($voucher->fresh()->is_active);

        // Three nights ending on the final stay date, recorded on that date.
        $redemption = app(VoucherRedemptionService::class)->redeem($issued, [
            'check_in_date' => '2027-03-28',
            'check_out_date' => '2027-03-31',
        ]);

        $this->assertSame('2027-03-28', $redemption->check_in_date->toDateString());
        $this->assertSame('redeemed', $issued->fresh()->status);
    }

    public function test_redemption_after_the_stay_period_is_refused(): void
    {
        $issued = $this->issue($this->promo());
        $this->atBali('2027-04-01 00:00:00');

        $this->expectExceptionMessage('Voucher has expired.');
        app(VoucherRedemptionService::class)->redeem($issued, ['check_in_date' => '2027-03-01', 'check_out_date' => '2027-03-04']);
    }

    public function test_emails_pdf_verification_and_order_page_use_the_issued_snapshot(): void
    {
        $voucher = $this->promo(['terms_conditions' => '<h3>Usage Terms</h3><ul><li><p>The voucher is valid for 12 months from the date of purchase.</p></li><li><p>Advance reservation is required.</p></li></ul>']);
        $issued = $this->issue($voucher);
        $voucher->update(['stay_end_date' => '2027-06-30']);
        $order = $issued->orderItem->order;

        $html = [
            view('emails.voucher.purchase-success', ['voucher' => $issued, 'order' => $order, 'isGift' => false])->render(),
            view('emails.voucher.gift-delivery', ['voucher' => $issued, 'order' => $order, 'isGift' => true])->render(),
            view('pdf.voucher', ['voucher' => $issued])->render(),
            view('voucher.verify', ['issuedVoucher' => $issued])->render(),
        ];

        foreach ($html as $document) {
            $this->assertStringContainsString('1 January 2027 – 31 March 2027', $document);
            $this->assertStringContainsString('1 January 2027 – 28 March 2027', $document);
            $this->assertStringContainsString('3 nights', $document);
            $this->assertStringContainsString('Advance reservation is required.', $document);
            $this->assertStringNotContainsString('12 months', $document);
            $this->assertStringNotContainsString('June 2027', $document);
        }

        $this->assertStringStartsWith('%PDF', app(VoucherPdfService::class)->render($issued));

        $this->withSession(['voucher.order_access.'.$order->order_number => 'access-token'])
            ->get(self::SITE.'/order/'.$order->order_number)
            ->assertOk()
            ->assertSee('Stay: 1 January 2027 – 31 March 2027');
    }

    public function test_default_terms_lose_the_one_year_line_only_for_fixed_period(): void
    {
        $formatter = app(VoucherTermsFormatter::class);
        $period = FixedPeriodValidity::fromArray($this->fixedPeriodAttributes());

        $fixed = $formatter->sections(null, $period);
        $this->assertStringNotContainsString('12 months', $fixed[0]['html']);
        $this->assertStringContainsString('Advance reservation is required', $fixed[0]['html']);
        $this->assertStringContainsString('Minimum Stay: 3 nights', $fixed[0]['html']);
        $this->assertStringContainsString('12 months', $formatter->sections(null)[0]['html']);
    }

    private function purchaser(): array
    {
        return [
            'purchaser_first_name' => 'Test',
            'purchaser_last_name' => 'Guest',
            'purchaser_email' => 'guest@example.com',
            'billing_country_code' => 'ID',
        ];
    }
}
