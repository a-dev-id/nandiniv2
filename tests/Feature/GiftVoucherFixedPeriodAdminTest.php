<?php

namespace Tests\Feature;

use App\Filament\Resources\IssuedVouchers\Pages\ListIssuedVouchers;
use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\EditVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesFixedPeriodVouchers;
use Tests\TestCase;

class GiftVoucherFixedPeriodAdminTest extends TestCase
{
    use CreatesFixedPeriodVouchers;
    use RefreshDatabase;

    private const FIXED_FIELDS = ['booking_start_date', 'booking_expiry_date', 'stay_start_date', 'stay_end_date', 'minimum_stay_nights'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpVoucherSite();
        $this->atBali('2027-02-01 10:00:00');
        $this->actingAs(User::factory()->create());
    }

    public function test_fixed_period_fields_appear_only_for_fixed_period(): void
    {
        $component = Livewire::test(CreateVoucher::class)
            ->assertFormSet(['validity_type' => Voucher::VALIDITY_STANDARD])
            ->assertFormFieldVisible('validity_days');

        foreach (self::FIXED_FIELDS as $field) {
            $component->assertFormFieldHidden($field);
        }

        $component->fillForm(['validity_type' => Voucher::VALIDITY_FIXED_PERIOD])->assertFormFieldHidden('validity_days');

        foreach (self::FIXED_FIELDS as $field) {
            $component->assertFormFieldVisible($field);
        }
    }

    public function test_a_fixed_period_voucher_can_be_created_and_edited(): void
    {
        Livewire::test(CreateVoucher::class)
            ->fillForm($this->form())
            ->call('create')
            ->assertHasNoFormErrors();

        $voucher = Voucher::query()->firstOrFail();
        $this->assertSame('2027-03-29', $voucher->booking_expiry_date->toDateString());
        $this->assertSame('2027-03-29', $voucher->sales_close_date->toDateString());
        $this->assertSame(3, $voucher->minimum_stay_nights);

        Livewire::test(EditVoucher::class, ['record' => $voucher->getRouteKey()])
            ->fillForm(['booking_expiry_date' => '2027-03-15'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2027-03-15', $voucher->fresh()->booking_expiry_date->toDateString());
        $this->assertTrue($voucher->fresh()->is_active);
    }

    public function test_standard_voucher_needs_none_of_the_fixed_fields(): void
    {
        Livewire::test(CreateVoucher::class)
            ->fillForm(['title' => 'Standard', 'slug' => 'standard', 'selling_price' => 100, 'price_options' => [], 'gallery_images' => []])
            ->call('create')
            ->assertHasNoFormErrors();

        $voucher = Voucher::query()->firstOrFail();
        $this->assertSame(Voucher::VALIDITY_STANDARD, $voucher->validity_type);
        $this->assertSame(365, $voucher->validity_days);
        $this->assertNull($voucher->sales_close_date);
    }

    public static function invalidConfigurations(): array
    {
        return [
            'expiry not after start' => [['booking_expiry_date' => '2027-01-01'], 'booking_expiry_date'],
            'stay end not after start' => [['stay_end_date' => '2027-01-01'], 'stay_end_date'],
            'zero nights' => [['minimum_stay_nights' => 0], 'minimum_stay_nights'],
            'fractional nights' => [['minimum_stay_nights' => 1.5], 'minimum_stay_nights'],
            'stay period too short' => [['stay_end_date' => '2027-01-03'], 'minimum_stay_nights'],
            'no purchasable day' => [['booking_start_date' => '2027-03-30', 'booking_expiry_date' => '2027-04-30'], 'minimum_stay_nights'],
            'missing booking start' => [['booking_start_date' => null], 'booking_start_date'],
            'already expired but active' => [['booking_expiry_date' => '2027-01-20'], 'is_active'],
        ];
    }

    #[DataProvider('invalidConfigurations')]
    public function test_invalid_configurations_are_rejected(array $overrides, string $field): void
    {
        Livewire::test(CreateVoucher::class)
            ->fillForm($this->form($overrides))
            ->call('create')
            ->assertHasFormErrors([$field]);

        $this->assertSame(0, Voucher::query()->count());
    }

    public function test_table_shows_status_filters_and_blocks_activating_an_expired_voucher(): void
    {
        $standard = Voucher::factory()->create();
        $active = $this->promo();
        $upcoming = $this->promo(['booking_start_date' => '2027-03-01']);
        $expired = $this->promo(['booking_expiry_date' => '2027-02-10']);
        $inactive = $this->promo(['is_active' => false]);
        $this->atBali('2027-02-10 00:00:00');
        $this->artisan('gift-vouchers:expire');

        Livewire::test(ListVouchers::class)
            ->assertOk()
            ->assertSee(['Availability Status', 'Upcoming', 'Expired', 'Manually Inactive', 'Fixed Period', 'Automatically expired at'])
            ->filterTable('availability', 'active')
            ->assertCanSeeTableRecords([$standard, $active])
            ->assertCanNotSeeTableRecords([$upcoming, $expired, $inactive])
            ->filterTable('availability', 'upcoming')
            ->assertCanSeeTableRecords([$upcoming])
            ->assertCanNotSeeTableRecords([$active])
            ->filterTable('availability', 'expired')
            ->assertCanSeeTableRecords([$expired])
            ->assertCanNotSeeTableRecords([$inactive])
            ->filterTable('availability', 'inactive')
            ->assertCanSeeTableRecords([$inactive])
            ->assertCanNotSeeTableRecords([$expired])
            ->resetTableFilters()
            ->filterTable('validity', 'standard')
            ->assertCanSeeTableRecords([$standard])
            ->assertCanNotSeeTableRecords([$active])
            ->filterTable('validity', 'fixed')
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$standard])
            ->assertTableColumnExists('is_active')
            ->call('updateTableColumnState', 'is_active', (string) $expired->getKey(), true);

        $this->assertFalse($expired->fresh()->is_active);
    }

    public function test_staff_redeem_with_stay_dates_from_the_admin_panel(): void
    {
        $issued = $this->issue($this->promo());

        Livewire::test(ListIssuedVouchers::class)
            ->callTableAction('redeem', $issued, ['check_in_date' => '2027-02-10', 'check_out_date' => '2027-02-11']);
        $this->assertSame('active', $issued->fresh()->status);

        Livewire::test(ListIssuedVouchers::class)
            ->callTableAction('redeem', $issued, ['check_in_date' => '2027-02-10', 'check_out_date' => '2027-02-13'])
            ->assertHasNoTableActionErrors();
        $this->assertSame('redeemed', $issued->fresh()->status);
    }

    private function form(array $overrides = []): array
    {
        return array_merge($this->fixedPeriodAttributes(), [
            'title' => 'Ultimate Getaway',
            'slug' => 'ultimate-getaway',
            'selling_price' => 1000000,
            // The create form opens each repeater with one blank row.
            'price_options' => [],
            'gallery_images' => [],
        ], $overrides);
    }
}
