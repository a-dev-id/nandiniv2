<?php

namespace Tests\Feature;

use App\Models\Voucher;
use App\Services\Voucher\GiftVoucherExpirationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Concerns\CreatesFixedPeriodVouchers;
use Tests\TestCase;

class GiftVoucherExpirationCronTest extends TestCase
{
    use CreatesFixedPeriodVouchers;
    use RefreshDatabase;

    private const URL = 'http://voucher.nandinibali.test/cron/gift-vouchers/expire';

    private const TOKEN = 'test-cron-token-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVoucherSite();
        config(['services.gift_vouchers.expiration_cron_token' => self::TOKEN]);
        $this->atBali('2027-02-01 10:00:00');
    }

    public function test_it_deactivates_only_active_fixed_period_vouchers_that_reached_expiry(): void
    {
        $today = $this->promo();
        $missed = $this->promo(['booking_expiry_date' => '2027-03-01']);
        $future = $this->promo(['booking_expiry_date' => '2027-03-30']);
        $manual = $this->promo(['is_active' => false]);
        $standard = Voucher::factory()->create(['booking_expiry_date' => '2027-01-01']);
        $this->atBali('2027-03-29 00:00:00');

        $this->cron()->assertOk()
            ->assertExactJsonStructure(['success', 'message', 'timezone', 'execution_date', 'processed', 'deactivated', 'execution_time_ms'])
            ->assertJson([
                'success' => true,
                'message' => 'Gift voucher expiration completed successfully.',
                'timezone' => 'Asia/Makassar',
                'execution_date' => '2027-03-29',
                'processed' => 3,
                'deactivated' => 2,
            ])
            ->assertHeader('Cache-Control', 'no-store, private');

        foreach ([$today, $missed] as $voucher) {
            $this->assertFalse($voucher->fresh()->is_active);
            $this->assertNotNull($voucher->fresh()->auto_expired_at);
            $this->assertSame('expired', $voucher->fresh()->deactivation_reason);
            $this->assertSame('expired', $voucher->fresh()->availabilityStatus());
        }

        $this->assertTrue($future->fresh()->is_active);
        $this->assertTrue($standard->fresh()->is_active);
        $this->assertNull($manual->fresh()->auto_expired_at);
        $this->assertSame('manual', $manual->fresh()->deactivation_reason);
        $this->assertSame('inactive', $manual->fresh()->availabilityStatus());
    }

    public function test_repeated_runs_change_nothing(): void
    {
        $voucher = $this->promo();
        $this->atBali('2027-03-29 00:00:00');
        $this->cron()->assertJson(['deactivated' => 1]);
        $first = $voucher->fresh();

        $this->atBali('2027-03-29 00:05:00');
        $this->cron()->assertOk()->assertJson(['processed' => 1, 'deactivated' => 0]);

        $this->assertEquals($first->auto_expired_at, $voucher->fresh()->auto_expired_at);
        $this->assertEquals($first->updated_at, $voucher->fresh()->updated_at);
    }

    public function test_nothing_expired(): void
    {
        $this->promo();

        $this->cron()->assertOk()->assertJson([
            'success' => true,
            'message' => 'No expired gift vouchers found.',
            'processed' => 0,
            'deactivated' => 0,
        ]);
    }

    public function test_issued_vouchers_and_other_columns_are_left_alone(): void
    {
        $voucher = $this->promo();
        $issued = $this->issue($voucher);
        $before = DB::table('vouchers')->find($voucher->id);
        $issuedBefore = DB::table('issued_vouchers')->find($issued->id);
        $this->atBali('2027-03-29 00:00:00');

        $this->cron()->assertOk();

        $changed = array_keys(array_diff_assoc((array) DB::table('vouchers')->find($voucher->id), (array) $before));
        sort($changed);
        $this->assertSame(['auto_expired_at', 'deactivation_reason', 'is_active', 'updated_at'], $changed);
        $this->assertEquals($issuedBefore, DB::table('issued_vouchers')->find($issued->id));
    }

    public function test_an_overlapping_run_is_refused(): void
    {
        $voucher = $this->promo();
        $this->atBali('2027-03-29 00:00:00');
        $lock = Cache::lock(GiftVoucherExpirationService::LOCK, 300);
        $this->assertTrue($lock->get());

        $this->cron()->assertStatus(429)->assertJson(['success' => false]);
        $this->artisan('gift-vouchers:expire')->expectsOutputToContain('already running')->assertSuccessful();
        $this->assertTrue($voucher->fresh()->is_active);

        $lock->release();
        $this->cron()->assertOk()->assertJson(['deactivated' => 1]);
    }

    public function test_expired_voucher_needs_new_dates_and_a_manual_reactivation(): void
    {
        $voucher = $this->promo();
        $this->atBali('2027-03-29 00:00:00');
        $this->cron();

        try {
            $voucher->fresh()->update(['is_active' => true]);
            $this->fail('Activation should have been refused.');
        } catch (ValidationException) {
            $this->assertFalse($voucher->fresh()->is_active);
        }

        $voucher->fresh()->update(['booking_expiry_date' => '2027-06-01', 'stay_end_date' => '2027-06-30']);
        $this->cron()->assertJson(['deactivated' => 0]);
        $this->assertFalse($voucher->fresh()->is_active);
        $this->assertFalse($voucher->fresh()->isAvailableForPurchase());
        $this->assertSame('inactive', $voucher->fresh()->availabilityStatus());
        $this->assertTrue(Voucher::query()->withAvailabilityStatus('inactive')->whereKey($voucher->id)->exists());

        $voucher->fresh()->update(['is_active' => true]);
        $this->assertTrue($voucher->fresh()->isAvailableForPurchase());
        $this->assertNull($voucher->fresh()->auto_expired_at);
        $this->assertNull($voucher->fresh()->deactivation_reason);
        $this->cron()->assertJson(['deactivated' => 0]);
        $this->assertTrue($voucher->fresh()->is_active);
    }

    public function test_it_rejects_missing_wrong_or_unconfigured_tokens_without_touching_data(): void
    {
        $voucher = $this->promo();
        $this->atBali('2027-03-29 00:00:00');
        $unauthorized = ['success' => false, 'message' => 'Unauthorized.'];

        $this->getJson(self::URL)->assertStatus(401)->assertExactJson($unauthorized);
        $this->withToken('wrong')->getJson(self::URL)->assertStatus(401)->assertExactJson($unauthorized);
        foreach (['?token=', '?token=wrong', '?token[]='.self::TOKEN] as $query) {
            $this->getJson(self::URL.$query)->assertStatus(401)->assertExactJson($unauthorized);
        }

        config(['services.gift_vouchers.expiration_cron_token' => '']);
        $this->withToken('')->getJson(self::URL)->assertStatus(401);
        config(['services.gift_vouchers.expiration_cron_token' => null]);
        $this->withToken(self::TOKEN)->getJson(self::URL)->assertStatus(401);
        $this->getJson(self::URL.'?token='.self::TOKEN)->assertStatus(401);
        $this->getJson(self::URL.'?token=')->assertStatus(401);

        $this->assertTrue($voucher->fresh()->is_active);
    }

    public function test_it_accepts_the_token_in_the_url_without_logging_or_returning_it(): void
    {
        $voucher = $this->promo();
        $this->atBali('2027-03-29 00:00:00');
        Log::spy();

        $response = $this->getJson(self::URL.'?token='.self::TOKEN)->assertOk()->assertJson(['deactivated' => 1]);

        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());
        $this->assertFalse($voucher->fresh()->is_active);
        Log::shouldHaveReceived('info')->withArgs(
            fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), self::TOKEN)
        )->once();
    }

    public function test_it_requires_https_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->cron()->assertStatus(403);
        $this->withToken(self::TOKEN)->getJson(str_replace('http://', 'https://', self::URL))->assertOk();
    }

    public function test_it_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->getJson(self::URL)->assertStatus(401);
        }

        $this->cron()->assertStatus(429);
    }

    public function test_it_works_while_voucher_sales_are_switched_off(): void
    {
        config(['features.disable_voucher_feature' => true]);

        $this->cron()->assertOk();
    }

    public function test_route_sets_no_cookies_and_exists_only_on_the_voucher_domain(): void
    {
        $response = $this->cron()->assertOk();

        $this->assertSame([], $response->headers->getCookies());
        $this->withToken(self::TOKEN)->getJson('http://nandinibali.test/cron/gift-vouchers/expire')->assertNotFound();
    }

    public function test_failures_return_a_generic_error_and_never_log_the_token(): void
    {
        Log::spy();
        $this->app->bind(GiftVoucherExpirationService::class, fn () => new class extends GiftVoucherExpirationService
        {
            public function expire(): ?array
            {
                throw new RuntimeException('SQLSTATE secret detail');
            }
        });

        $response = $this->cron()->assertStatus(500)->assertExactJson([
            'success' => false,
            'message' => 'Gift voucher expiration failed.',
        ]);

        $this->assertStringNotContainsString(self::TOKEN, $response->getContent());
    }

    public function test_database_errors_are_logged_by_the_service_and_release_the_lock(): void
    {
        Log::spy();
        // Fail the query itself: changing the schema would commit the test transaction on MySQL.
        DB::connection()->beforeExecuting(function (string $query): void {
            if (str_contains($query, 'booking_expiry_date')) {
                throw new RuntimeException('Simulated database failure.');
            }
        });

        $this->cron()->assertStatus(500)->assertJsonMissingPath('exception');

        Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context): bool {
            return $message === 'Gift voucher expiration failed.'
                && ! str_contains($context['exception']->getMessage(), self::TOKEN);
        })->once();
        $this->assertTrue(Cache::lock(GiftVoucherExpirationService::LOCK, 1)->get());
    }

    public function test_logs_only_when_something_changed(): void
    {
        $this->promo();
        Log::spy();
        $this->cron();
        Log::shouldNotHaveReceived('info');

        $this->atBali('2027-03-29 00:00:00');
        $this->cron();

        Log::shouldHaveReceived('info')->withArgs(
            fn (string $message, array $context): bool => $context['deactivated'] === 1
                && ! str_contains(json_encode($context), self::TOKEN)
        )->once();
    }

    public function test_artisan_command_gives_the_same_result_as_the_http_route(): void
    {
        $this->promo();
        $this->promo(['is_active' => false]);
        $this->atBali('2027-03-29 00:00:00');

        $this->assertSame(0, Artisan::call('gift-vouchers:expire'));
        $output = Artisan::output();

        $this->assertStringContainsString('2027-03-29', $output);
        $this->assertStringContainsString('found: 2', $output);
        $this->assertStringContainsString('deactivated: 1', $output);
        $this->cron()->assertJson(['processed' => 2, 'deactivated' => 0]);
    }

    private function cron()
    {
        return $this->withToken(self::TOKEN)->getJson(self::URL);
    }
}
