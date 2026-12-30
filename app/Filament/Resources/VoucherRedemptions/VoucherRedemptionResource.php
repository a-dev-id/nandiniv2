<?php

namespace App\Filament\Resources\VoucherRedemptions;

use App\Filament\Resources\VoucherRedemptions\Pages\ListVoucherRedemptions;
use App\Filament\Resources\VoucherRedemptions\Pages\ViewVoucherRedemption;
use App\Models\VoucherRedemption;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Placeholder;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class VoucherRedemptionResource extends Resource
{
    protected static ?string $model = VoucherRedemption::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    protected static string|UnitEnum|null $navigationGroup = 'Vouchers';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Placeholder::make('voucher')->content(fn($record) => $record?->issuedVoucher?->voucher_code),
            Placeholder::make('amount')->content(fn($record) => $record?->amount),
            Placeholder::make('department')->content(fn($record) => $record?->department ?: '-'),
            Placeholder::make('check_in_date')->label('Check-in')->content(fn($record) => $record?->check_in_date?->format('d M Y') ?? '-'),
            Placeholder::make('check_out_date')->label('Check-out')->content(fn($record) => $record?->check_out_date?->format('d M Y') ?? '-'),
            Placeholder::make('notes')->content(fn($record) => $record?->notes ?: '-'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('issuedVoucher.voucher_code')->label('Voucher')->searchable(),
            TextColumn::make('department')->searchable(),
            TextColumn::make('reference_number')->searchable(),
            TextColumn::make('check_in_date')->label('Check-in')->date('d M Y')->placeholder('-')->toggleable(),
            TextColumn::make('check_out_date')->label('Check-out')->date('d M Y')->placeholder('-')->toggleable(),
            TextColumn::make('amount')->money('IDR', divideBy: 1),
            TextColumn::make('redeemed_at')->dateTime('d M Y H:i')->sortable(),
        ])->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVoucherRedemptions::route('/'),
            'view' => ViewVoucherRedemption::route('/{record}'),
        ];
    }
}
