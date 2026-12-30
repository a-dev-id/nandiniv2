<?php

namespace App\Services\Payments\Flywire;

use App\Models\VoucherOrder;

/**
 * Compares the amount Flywire reports with the order total.
 *
 * The checkout widget receives the amount from the browser, so a customer can change it.
 * Flywire reports what the recipient actually receives in subunits (IDR 1,633,500 is
 * sent as 163350000).
 */
final class FlywirePaymentAmount
{
    private const ZERO_DECIMAL_CURRENCIES = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /**
     * Null when the payload is acceptable or carries no amount at all, otherwise the
     * details staff need to review the payment.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    public static function mismatch(VoucherOrder $order, array $payload): ?array
    {
        $amount = self::first($payload, ['data.amount_to', 'amount_to', 'data.amount', 'amount']);

        if ($amount === null) {
            return null;
        }

        $currency = strtoupper((string) (self::first($payload, ['data.currency_to', 'currency_to']) ?? $order->currency));
        $factor = in_array($currency, self::ZERO_DECIMAL_CURRENCIES, true) ? 1 : 100;
        $expected = (int) $order->total_amount * $factor;

        if ($currency === strtoupper((string) $order->currency) && is_numeric($amount) && (int) round((float) $amount) >= $expected) {
            return null;
        }

        return [
            'expected_subunits' => $expected,
            'expected_currency' => strtoupper((string) $order->currency),
            'received_subunits' => is_scalar($amount) ? (string) $amount : null,
            'received_currency' => $currency,
        ];
    }

    /** @param  array<string, mixed>  $payload */
    public static function isPresent(array $payload): bool
    {
        return self::first($payload, ['data.amount_to', 'amount_to', 'data.amount', 'amount']) !== null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<int, string>  $keys
     */
    private static function first(array $payload, array $keys): mixed
    {
        foreach ($keys as $key) {
            $value = data_get($payload, $key);

            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return null;
    }
}
