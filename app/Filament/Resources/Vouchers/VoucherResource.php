<?php

namespace App\Filament\Resources\Vouchers;

use App\Filament\Resources\Vouchers\Pages\CreateVoucher;
use App\Filament\Resources\Vouchers\Pages\EditVoucher;
use App\Filament\Resources\Vouchers\Pages\ListVouchers;
use App\Filament\Resources\Vouchers\Schemas\VoucherForm;
use App\Models\Voucher;
use App\Services\Voucher\FixedPeriodValidity;
use App\Services\Voucher\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class VoucherResource extends Resource
{
    protected static ?string $model = Voucher::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Vouchers';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return VoucherForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->reorderRecordsTriggerAction(
                fn (Action $action, bool $isReordering) => $action
                    ->button()
                    ->label($isReordering ? 'Done sorting' : 'Sort vouchers')
            )
            ->columns([
                ImageColumn::make('preview_image')
                    ->label('Image')
                    ->square()
                    ->size(56),
                TextColumn::make('title')->searchable()->sortable()->description(fn ($record) => $record->sku),
                TextColumn::make('category.name')->label('Category')->sortable(),
                TextColumn::make('voucher_type')->badge(),
                TextColumn::make('selling_price')
                    ->label('Price')
                    ->formatStateUsing(fn ($state, Voucher $record): string => app(MoneyFormatter::class)->format($record->discounted_price, $record->currency).app(MoneyFormatter::class)->priceTypeSuffix($record->price_type))
                    ->description(fn (Voucher $record): ?string => $record->has_discount ? $record->discount_percentage.'% off '.app(MoneyFormatter::class)->format($record->selling_price, $record->currency) : null)
                    ->sortable(),
                ToggleColumn::make('is_featured')->label('Featured'),
                ToggleColumn::make('is_active')
                    ->label('Active')
                    // An expired promotion needs new dates before it can be switched on.
                    ->disabled(fn (Voucher $record): bool => ! $record->is_active && (bool) $record->fixedPeriod()?->isSalesClosed()),
                TextColumn::make('availability')
                    ->label('Availability Status')
                    ->badge()
                    ->state(fn (Voucher $record): string => $record->availabilityStatus())
                    ->formatStateUsing(fn (string $state): string => Voucher::AVAILABILITY_LABELS[$state])
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'upcoming' => 'info',
                        'expired' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (Voucher $record): ?string => match (true) {
                        $record->auto_expired_at !== null => 'Automatically expired at '.$record->auto_expired_at->timezone(FixedPeriodValidity::TIMEZONE)->format('d M Y H:i'),
                        $record->deactivation_reason === Voucher::DEACTIVATED_MANUALLY => 'Disabled by an administrator',
                        default => null,
                    }),
                TextColumn::make('validity_type')
                    ->label('Validity Type')
                    ->formatStateUsing(fn (string $state): string => $state === Voucher::VALIDITY_FIXED_PERIOD ? 'Fixed Period' : 'Standard Validity'),
                TextColumn::make('booking_period')
                    ->label('Booking Period')
                    ->state(fn (Voucher $record): ?string => $record->fixedPeriod()?->bookingPeriodLabel())
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('stay_period')
                    ->label('Stay Period')
                    ->state(fn (Voucher $record): ?string => $record->fixedPeriod()?->stayPeriodLabel())
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('minimum_stay')
                    ->label('Minimum Stay')
                    ->state(fn (Voucher $record): ?string => $record->fixedPeriod()?->nightsLabel())
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('updated_at')
                    ->label('Last updated at')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sort_order')
                    ->label('Order')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('validity')
                    ->label('Validity Type')
                    ->options(['standard' => 'Standard Validity', 'fixed' => 'Fixed Period'])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'standard' => $query->where('validity_type', '!=', Voucher::VALIDITY_FIXED_PERIOD),
                        'fixed' => $query->where('validity_type', Voucher::VALIDITY_FIXED_PERIOD),
                        default => $query,
                    }),
                SelectFilter::make('availability')
                    ->label('Availability Status')
                    ->options(['active' => 'Active', 'upcoming' => 'Upcoming', 'expired' => 'Expired', 'inactive' => 'Inactive'])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->withAvailabilityStatus($data['value'])
                        : $query),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVouchers::route('/'),
            'create' => CreateVoucher::route('/create'),
            'edit' => EditVoucher::route('/{record}/edit'),
        ];
    }
}
