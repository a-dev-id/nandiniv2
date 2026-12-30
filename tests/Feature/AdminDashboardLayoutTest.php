<?php

namespace Tests\Feature;

use App\Filament\Widgets\AffiliateOverview;
use App\Filament\Widgets\BookingSyncOverview;
use App\Filament\Widgets\MembershipOverview;
use App\Filament\Widgets\VoucherOverview;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminDashboardLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_dashboard_widgets_are_listed_in_the_expected_order(): void
    {
        $this->actingAsAdministrator();

        $this->assertSame([
            AccountWidget::class,
            FilamentInfoWidget::class,
            BookingSyncOverview::class,
            AffiliateOverview::class,
            MembershipOverview::class,
            VoucherOverview::class,
        ], array_values((new Dashboard)->getVisibleWidgets()));
    }

    #[DataProvider('cards')]
    public function test_card_is_collapsible_and_expanded_on_every_load(string $widget, string $heading): void
    {
        $this->actingAsAdministrator();

        // Two separate mounts stand in for opening and then refreshing the page.
        foreach (range(1, 2) as $load) {
            $html = Livewire::test($widget)->assertSee($heading)->html();

            $this->assertMatchesRegularExpression('/isCollapsed:\s+false\s*,/', $html);
            $this->assertStringContainsString('fi-section-collapse-btn', $html);
            $this->assertStringContainsString('aria-expanded="true"', $html);
            // A persisted state would override the expanded default after a refresh.
            $this->assertStringNotContainsString('$persist', $html);
        }
    }

    public static function cards(): array
    {
        return [
            'booking synchronization' => [BookingSyncOverview::class, 'Booking Synchronization'],
            'affiliate overview' => [AffiliateOverview::class, 'Affiliate Overview'],
            'member overview' => [MembershipOverview::class, 'Member Overview'],
            'voucher overview' => [VoucherOverview::class, 'Voucher Overview'],
        ];
    }

    public function test_affiliate_overview_stays_hidden_without_affiliate_permissions(): void
    {
        $this->actingAs(User::factory()->create());

        $this->assertNotContains(AffiliateOverview::class, (new Dashboard)->getVisibleWidgets());
    }

    private function actingAsAdministrator(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['slug' => Role::ADMINISTRATOR], ['name' => 'Administrator']));

        $this->actingAs($user);
    }
}
