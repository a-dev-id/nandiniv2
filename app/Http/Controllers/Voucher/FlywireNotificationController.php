<?php

namespace App\Http\Controllers\Voucher;

use App\Http\Controllers\Controller;
use App\Models\VoucherOrder;
use App\Models\VoucherPaymentEvent;
use App\Services\Payments\Flywire\FlywireStatusMapper;
use App\Services\Payments\Flywire\FlywireWebhookVerifier;
use App\Services\Voucher\VoucherIssuer;
use App\Services\Voucher\VoucherPaymentApplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FlywireNotificationController extends Controller
{
    public function __invoke(
        Request $request,
        FlywireWebhookVerifier $verifier,
        FlywireStatusMapper $mapper,
        VoucherIssuer $issuer,
        VoucherPaymentApplier $applier,
    ): JsonResponse {
        $rawBody = $request->getContent();
        $digest = $request->header('X-Flywire-Digest');

        abort_unless($verifier->isValid($rawBody, $digest), 403);

        $payload = json_decode($rawBody, true);
        abort_unless(is_array($payload), 400);

        $status = $this->resolveStatus($payload);

        $fingerprint = hash('sha256', implode('|', [
            data_get($payload, 'id', ''),
            data_get($payload, 'event_id', ''),
            data_get($payload, 'payment.id', data_get($payload, 'data.payment_id', data_get($payload, 'payment_id', ''))),
            $rawBody,
        ]));

        $event = VoucherPaymentEvent::query()->firstOrCreate(
            ['event_fingerprint' => $fingerprint],
            [
                'gateway' => 'flywire',
                'gateway_payment_id' => data_get($payload, 'payment.id', data_get($payload, 'data.payment_id', data_get($payload, 'payment_id'))),
                'event_type' => data_get($payload, 'event_type', data_get($payload, 'type')),
                'gateway_status' => $status,
                'signature_valid' => true,
                'payload' => $payload,
            ]
        );

        if ($event->processed_at) {
            if ($event->voucher_order_id) {
                $orderAlreadyPaid = VoucherOrder::query()
                    ->whereKey($event->voucher_order_id)
                    ->where('payment_status', 'paid')
                    ->exists();

                if ($orderAlreadyPaid || ! $mapper->shouldIssue($status)) {
                    $issuer->deliverUndeliveredForOrder((int) $event->voucher_order_id);

                    return response()->json(['ok' => true, 'duplicate' => true]);
                }
            } else {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }
        }

        // Looked up before the transaction on purpose. Under InnoDB's REPEATABLE READ a plain
        // read inside it would fix the snapshot before the order lock is held, and a waiting
        // callback would then not see the vouchers the first one had just issued.
        $orderNumber = data_get($payload, 'data.external_reference')
            ?: data_get($payload, 'external_reference')
            ?: data_get($payload, 'payment.external_reference')
            ?: data_get($payload, 'reference');

        $paymentId = data_get($payload, 'data.payment_id')
            ?: data_get($payload, 'payment.id')
            ?: data_get($payload, 'payment_id');

        // The order number decides. The payment id is only a fallback, and never when
        // empty: that would match any order still waiting for one.
        $orderId = filled($orderNumber)
            ? VoucherOrder::query()->where('order_number', $orderNumber)->value('id')
            : null;

        if (! $orderId && filled($paymentId)) {
            $orderId = VoucherOrder::query()->where('flywire_payment_id', $paymentId)->value('id');
        }

        try {
            DB::transaction(function () use ($event, $payload, $status, $applier, $orderId, $paymentId): void {
                if ($orderId) {
                    $applier->apply(
                        (int) $orderId,
                        $status,
                        $paymentId ? (string) $paymentId : null,
                        data_get($payload, 'data.payment_id', data_get($payload, 'payment.reference')),
                        $payload,
                    );
                } else {
                    Log::warning('Flywire notification did not match any voucher order.', ['voucher_payment_event_id' => $event->id]);
                }

                // Re-read, so a retried transaction writes every column again.
                VoucherPaymentEvent::query()->lockForUpdate()->findOrFail($event->id)->forceFill([
                    'voucher_order_id' => $orderId,
                    'gateway_status' => $status,
                    'processed_at' => now(),
                    'processing_error' => $orderId ? null : 'No matching voucher order.',
                ])->save();
            }, 3);
        } catch (\Throwable $e) {
            $event->newQuery()->whereKey($event->id)->update(['processing_error' => $e->getMessage()]);
            report($e);

            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Flywire callback version 2 uses event_type for the payment status.
     * Keep the older payload shapes as fallbacks for backwards compatibility.
     *
     * @param  array<string, mixed>  $payload
     */
    private function resolveStatus(array $payload): string
    {
        return (string) (data_get($payload, 'event_type')
            ?: data_get($payload, 'data.status')
            ?: data_get($payload, 'payment.status')
            ?: data_get($payload, 'status', 'unknown'));
    }
}
