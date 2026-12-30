<?php

namespace App\Filament\Resources\MiniPopups\Pages;

use App\Filament\Resources\MiniPopups\MiniPopupResource;
use App\Models\MiniPopupSetting;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMiniPopups extends ListRecords
{
    protected static string $resource = MiniPopupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('slideshowSettings')
                ->label('Slideshow Settings')
                ->icon(Heroicon::OutlinedCog6Tooth)
                ->color('gray')
                ->modalHeading('Slideshow Settings')
                ->modalDescription('Applies to all mini popups.')
                ->modalSubmitActionLabel('Save')
                ->fillForm(fn (): array => MiniPopupSetting::current()->only(['slide_seconds', 'pause_on_hover']))
                ->schema([
                    TextInput::make('slide_seconds')
                        ->label('Slide Duration')
                        ->helperText('How long each popup stays before the next one. A lower number is faster.')
                        ->suffix('seconds')
                        ->numeric()
                        ->step(0.5)
                        ->minValue(2)
                        ->maxValue(60)
                        ->required(),

                    Toggle::make('pause_on_hover')
                        ->label('Pause on Mouse Hover')
                        ->helperText('Stop the slideshow while a visitor\'s mouse is over the popup.'),
                ])
                ->action(function (array $data): void {
                    MiniPopupSetting::current()->fill($data)->save();

                    Notification::make()->title('Slideshow settings saved')->success()->send();
                }),

            CreateAction::make(),
        ];
    }
}
