<?php

namespace App\Services;

use App\Models\Hold;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(
        private HoldService $holdService,
        private ProductService $productService
    ) {}

    /**
     * Create an order from a valid hold
     * 
     * @throws \Exception
     */
    public function createOrderFromHold(int $holdId): Order
    {
        return DB::transaction(function () use ($holdId) {
            // Lock the hold for update
            $hold = Hold::with('product')->lockForUpdate()->find($holdId);

            if (!$hold) {
                throw new \Exception('Hold not found');
            }

            if (!$hold->isValid()) {
                throw new \Exception('Hold is invalid or expired');
            }

            // Check if hold has already been used
            if ($hold->order()->exists()) {
                throw new \Exception('Hold has already been used');
            }

            $product = $hold->product;

            // Create the order
            $order = Order::create([
                'product_id' => $product->id,
                'hold_id' => $hold->id,
                'quantity' => $hold->quantity,
                'unit_price' => $product->price,
                'total_price' => $product->price * $hold->quantity,
                'status' => 'pending',
            ]);

            // Mark hold as consumed
            $hold->markAsConsumed();

            Log::info('Order created from hold', [
                'order_id' => $order->id,
                'hold_id' => $hold->id,
                'product_id' => $product->id,
                'quantity' => $hold->quantity,
                'total_price' => $order->total_price,
            ]);

            return $order;
        });
    }

    /**
     * Get order by ID
     */
    public function getOrder(int $orderId): ?Order
    {
        return Order::with(['product', 'hold'])->find($orderId);
    }
}
