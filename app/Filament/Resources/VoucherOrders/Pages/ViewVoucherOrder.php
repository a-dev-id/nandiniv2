<?php

namespace App\Filament\Resources\VoucherOrders\Pages;

use App\Filament\Resources\VoucherOrders\VoucherOrderResource;
use App\Models\Role;
use App\Models\VoucherOrder;
use App\Services\Voucher\VoucherIssuer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Log;

class ViewVoucherOrder extends ViewRecord
{
    protected static string $resource = VoucherOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('issueAfterReview')
                ->label('Accept payment and issue vouchers')
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription('Flywire reported a different amount from the order total. Continue only after checking the payment in the Flywire portal. This cannot be undone.')
                ->visible(fn (VoucherOrder $record): bool => isset($record->metadata['payment_review'])
                    && $record->payment_status !== 'paid'
                    && (bool) auth()->user()?->hasRole(Role::ADMINISTRATOR))
                ->action(function (VoucherOrder $record, VoucherIssuer $issuer): void {
                    $metadata = $record->metadata;
                    $metadata['payment_review_accepted'] = $metadata['payment_review'] + [
                        'accepted_by_user_id' => auth()->id(),
                        'accepted_at' => now()->toIso8601String(),
                    ];
                    unset($metadata['payment_review']);
                    $record->forceFill(['metadata' => $metadata])->save();

                    $issuer->issueForOrder($record);

                    Log::warning('Voucher payment mismatch accepted by an administrator.', [
                        'voucher_order_id' => $record->id,
                        'user_id' => auth()->id(),
                    ]);

                    Notification::make()->title('Vouchers issued')->success()->send();
                    $this->redirect(static::getResource()::getUrl('view', ['record' => $record]));
                }),
        ];
    }
}
