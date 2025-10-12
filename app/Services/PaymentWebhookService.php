<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentWebhook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentWebhookService
{
    public function __construct(
        private ProductService $productService
    ) {}

    /**
     * Process payment webhook with idempotency
     * Handles duplicate webhooks and out-of-order delivery
     * 
     * @throws \Exception
     */
    public function processWebhook(
        string $idempotencyKey,
        int $orderId,
        string $status,
        ?array $payload = null
    ): array {
        // Check if webhook was already processed (idempotency check)
        $existingWebhook = PaymentWebhook::where('idempotency_key', $idempotencyKey)->first();

        if ($existingWebhook) {
            Log::info('Duplicate webhook received', [
                'idempotency_key' => $idempotencyKey,
                'order_id' => $orderId,
                'existing_webhook_id' => $existingWebhook->id,
            ]);

            return [
                'success' => true,
                'message' => 'Webhook already processed',
                'order_id' => $existingWebhook->order_id,
                'order_status' => $existingWebhook->order->status,
                'duplicate' => true,
            ];
        }

        return DB::transaction(function () use ($idempotencyKey, $orderId, $status, $payload) {
            // Wait for order to exist (handle out-of-order webhook)
            $maxAttempts = 10;
            $attempt = 0;
            $order = null;

            while ($attempt < $maxAttempts && !$order) {
                $order = Order::lockForUpdate()->find($orderId);
                
                if (!$order) {
                    $attempt++;
                    Log::warning('Order not found, waiting...', [
                        'order_id' => $orderId,
                        'attempt' => $attempt,
                    ]);
                    usleep(100000); // Wait 100ms
                }
            }

            if (!$order) {
                throw new \Exception('Order not found after maximum attempts');
            }

            // Create webhook record for idempotency
            $webhook = PaymentWebhook::create([
                'idempotency_key' => $idempotencyKey,
                'order_id' => $orderId,
                'status' => $status,
                'payload' => $payload,
            ]);

            Log::info('Processing payment webhook', [
                'webhook_id' => $webhook->id,
                'idempotency_key' => $idempotencyKey,
                'order_id' => $orderId,
                'webhook_status' => $status,
                'order_status' => $order->status,
            ]);

            // Process based on current order status to prevent double-processing
            if ($order->isPaid()) {
                Log::info('Order already paid, skipping', [
                    'order_id' => $orderId,
                ]);
                
                $webhook->markAsProcessed();
                
                return [
                    'success' => true,
                    'message' => 'Order already paid',
                    'order_id' => $order->id,
                    'order_status' => $order->status,
                    'already_processed' => true,
                ];
            }

            if ($order->isCancelled()) {
                Log::info('Order already cancelled, skipping', [
                    'order_id' => $orderId,
                ]);
                
                $webhook->markAsProcessed();
                
                return [
                    'success' => true,
                    'message' => 'Order already cancelled',
                    'order_id' => $order->id,
                    'order_status' => $order->status,
                    'already_processed' => true,
                ];
            }

            // Process the webhook
            if ($status === 'success') {
                // Mark order as paid and reduce stock
                $order->markAsPaid();
                
                Log::info('Payment successful, order marked as paid', [
                    'order_id' => $orderId,
                    'product_id' => $order->product_id,
                    'quantity' => $order->quantity,
                ]);

                // Invalidate product cache
                $this->productService->invalidateCache($order->product_id);

                $webhook->markAsProcessed();

                return [
                    'success' => true,
                    'message' => 'Payment successful, order completed',
                    'order_id' => $order->id,
                    'order_status' => 'paid',
                ];
            } else {
                // Payment failed, cancel order and release hold
                $order->cancel();
                
                Log::info('Payment failed, order cancelled', [
                    'order_id' => $orderId,
                    'hold_id' => $order->hold_id,
                ]);

                // Invalidate product cache
                $this->productService->invalidateCache($order->product_id);

                $webhook->markAsProcessed();

                return [
                    'success' => true,
                    'message' => 'Payment failed, order cancelled',
                    'order_id' => $order->id,
                    'order_status' => 'cancelled',
                ];
            }
        });
    }
}
