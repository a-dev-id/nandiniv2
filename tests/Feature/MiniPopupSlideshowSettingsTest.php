<?php

namespace Tests\Feature;

use App\Filament\Resources\MiniPopups\Pages\ListMiniPopups;
use App\Models\MiniPopupSetting;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MiniPopupSlideshowSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::query()->create(['name' => 'Administrator', 'slug' => Role::ADMINISTRATOR]);
        $this->actingAs(User::factory()->create()->assignRole($role));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_slideshow_settings_are_saved_and_used_by_the_widget(): void
    {
        $this->blade('<x-mini-popup-widget />')
            ->assertSee('slideMilliseconds: 6500', false)
            ->assertSee('pauseOnHover: true', false);

        Livewire::test(ListMiniPopups::class)
            ->callAction('slideshowSettings', ['slide_seconds' => 4, 'pause_on_hover' => false])
            ->assertHasNoActionErrors();

        $this->assertSame(1, MiniPopupSetting::query()->count());
        $this->blade('<x-mini-popup-widget />')
            ->assertSee('slideMilliseconds: 4000', false)
            ->assertSee('pauseOnHover: false', false);
    }

    public function test_slide_duration_below_the_minimum_is_rejected(): void
    {
        Livewire::test(ListMiniPopups::class)
            ->callAction('slideshowSettings', ['slide_seconds' => 0, 'pause_on_hover' => true])
            ->assertHasActionErrors(['slide_seconds']);

        $this->assertSame(0, MiniPopupSetting::query()->count());
    }
}
