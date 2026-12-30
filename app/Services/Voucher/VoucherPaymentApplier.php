<?php

namespace App\Services\Voucher;

use App\Models\VoucherOrder;
use App\Services\Payments\Flywire\FlywirePaymentAmount;
use App\Services\Payments\Flywire\FlywireStatusMapper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies a gateway status to an order. The Flywire callback and the customer's "check
 * payment" button both come through here, so they follow the same rules.
 */
class VoucherPaymentApplier
{
    /** Statuses that describe a payment still on its way, or already successful. */
    private const NEVER_UNDOES_PAID = ['initiated', 'processed', 'guaranteed', 'delivered', 'unknown', ''];

    public function __construct(
        private readonly FlywireStatusMapper $mapper,
        private readonly VoucherIssuer $issuer,
    ) {}

    /** @param  array<string, mixed>  $payload  The signed callback or the gateway's payment record. */
    public function apply(int $orderId, string $status, ?string $paymentId, ?string $reference, array $payload): void
    {
        DB::transaction(function () use ($orderId, $status, $paymentId, $reference, $payload): void {
            $order = VoucherOrder::query()->lockForUpdate()->findOrFail($orderId);
            $issue = $this->mapper->shouldIssue($status);

            if ($order->payment_status === 'paid') {
                if ($this->isAnotherPayment($order, $paymentId)) {
                    // The order belongs to the payment that paid it. A second successful
                    // payment must be refunded by staff; anything else is an abandoned try.
                    if ($issue) {
                        $this->flagAdditionalPayment($order, (string) $paymentId);
                    }

                    return;
                }

                if (! $issue && in_array(strtolower(trim($status)), self::NEVER_UNDOES_PAID, true)) {
                    if (strtolower(trim($status)) === 'delivered') {
                        $order->forceFill(['flywire_status' => $status])->save();
                    }

                    return;
                }
            }

            $mismatch = $issue && $order->payment_status !== 'paid'
                ? FlywirePaymentAmount::mismatch($order, $payload)
                : null;

            if ($issue && ! FlywirePaymentAmount::isPresent($payload)) {
                Log::warning('Successful voucher payment carried no amount to verify.', ['voucher_order_id' => $order->id]);
            }

            $metadata = $order->metadata ?? [];

            if ($mismatch) {
                $metadata['payment_review'] = $mismatch + ['payment_id' => $paymentId, 'status' => $status, 'flagged_at' => now()->toIso8601String()];

                Log::warning('Voucher payment amount does not match the order; vouchers held for review.', [
                    'voucher_order_id' => $order->id,
                ] + $mismatch);
            } elseif ($issue) {
                unset($metadata['payment_review']);
            }

            $order->forceFill([
                'payment_status' => $mismatch ? 'processing' : $this->mapper->paymentStatus($status),
                'order_status' => $issue ? 'processing' : $order->order_status,
                'flywire_payment_id' => $paymentId ?: $order->flywire_payment_id,
                'flywire_payment_reference' => $reference ?: $order->flywire_payment_reference,
                'flywire_status' => $status,
                'metadata' => $metadata,
            ])->save();

            if ($issue && ! $mismatch) {
                $this->issuer->issueForOrder($order);
            }
        }, 3);
    }

    private function isAnotherPayment(VoucherOrder $order, ?string $paymentId): bool
    {
        return filled($paymentId) && filled($order->flywire_payment_id) && $paymentId !== $order->flywire_payment_id;
    }

    private function flagAdditionalPayment(VoucherOrder $order, string $paymentId): void
    {
        $metadata = $order->metadata ?? [];
        $metadata['additional_payment_ids'] = array_values(array_unique([...($metadata['additional_payment_ids'] ?? []), $paymentId]));
        $order->forceFill(['metadata' => $metadata])->save();

        Log::warning('A second successful payment arrived for a paid voucher order.', [
            'voucher_order_id' => $order->id,
            'payment_id' => $paymentId,
        ]);
    }
}
