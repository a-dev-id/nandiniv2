<?php

namespace Tests\Feature;

use App\Filament\Resources\MiniPopups\Pages\CreateMiniPopup;
use App\Filament\Resources\MiniPopups\Pages\ListMiniPopups;
use App\Models\MiniPopup;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MiniPopupScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_popup_shows_from_its_start_date_through_its_end_date(): void
    {
        $this->popup('Dated offer', ['valid_start_date' => '2026-12-14', 'valid_end_date' => '2026-12-20']);

        foreach ([
            '2026-12-13 23:59' => false,
            '2026-12-14 00:00' => true,
            '2026-12-20 23:59' => true,
            '2026-12-21 00:00' => false,
        ] as $moment => $visible) {
            $this->travelTo($moment);
            $this->assertSame($visible, MiniPopup::query()->published()->exists(), $moment);
        }
    }

    public function test_offer_cron_url_also_syncs_mini_popups(): void
    {
        $this->travelTo('2026-12-14 08:00');
        config(['services.offers.publication_cron_token' => 'secret']);

        $starting = $this->popup('Starting', ['is_active' => false, 'valid_start_date' => '2026-12-14']);
        $expired = $this->popup('Expired', ['valid_end_date' => '2026-12-13']);
        $undatedOff = $this->popup('Undated off', ['is_active' => false]);

        $this->get(route('cron.offers.publication', 'secret'))
            ->assertOk()
            ->assertJsonPath('mini_popups.activated', 1)
            ->assertJsonPath('mini_popups.deactivated_expired', 1);

        $this->assertTrue($starting->fresh()->is_active);
        $this->assertFalse($expired->fresh()->is_active);
        $this->assertFalse($undatedOff->fresh()->is_active);
    }

    public function test_dates_are_validated_and_listed_in_the_admin(): void
    {
        $role = Role::query()->create(['name' => 'Administrator', 'slug' => Role::ADMINISTRATOR]);
        $this->actingAs(User::factory()->create()->assignRole($role));
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        foreach ([['2026-12-14', null], [null, '2026-12-20'], ['2026-12-14', '2026-12-14']] as [$start, $end]) {
            Livewire::test(CreateMiniPopup::class)
                ->fillForm(['title' => 'Offer', 'valid_start_date' => $start, 'valid_end_date' => $end])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        Livewire::test(CreateMiniPopup::class)
            ->fillForm(['title' => 'Offer', 'valid_start_date' => '2026-12-14', 'valid_end_date' => '2026-12-13'])
            ->call('create')
            ->assertHasFormErrors(['valid_end_date']);

        Livewire::test(ListMiniPopups::class)->assertOk()->assertSee('Live');
    }

    private function popup(string $title, array $attributes): MiniPopup
    {
        return MiniPopup::query()->create(['title' => $title, 'is_active' => true, ...$attributes]);
    }
}
