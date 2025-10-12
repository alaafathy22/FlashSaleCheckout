<?php

namespace App\Services;

use App\Models\Hold;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HoldService
{
    private const HOLD_DURATION_MINUTES = 2;

    public function __construct(
        private ProductService $productService
    ) {}

    /**
     * Create a hold with pessimistic locking to prevent overselling
     * 
     * @throws \Exception
     */
    public function createHold(int $productId, int $quantity): Hold
    {
        return DB::transaction(function () use ($productId, $quantity) {
            // Lock the product row for update to prevent race conditions
            $product = Product::lockForUpdate()->find($productId);

            if (!$product) {
                throw new \Exception('Product not found');
            }

            // Calculate currently held quantity
            $heldQuantity = Hold::where('product_id', $productId)
                ->where('status', 'active')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->sum('quantity');

            $availableStock = $product->stock - $heldQuantity;

            Log::info('Creating hold', [
                'product_id' => $productId,
                'requested_quantity' => $quantity,
                'physical_stock' => $product->stock,
                'held_quantity' => $heldQuantity,
                'available_stock' => $availableStock,
            ]);

            // Check if enough stock is available
            if ($availableStock < $quantity) {
                throw new \Exception('Insufficient stock available');
            }

            // Create the hold
            $hold = Hold::create([
                'product_id' => $productId,
                'quantity' => $quantity,
                'status' => 'active',
                'expires_at' => now()->addMinutes(self::HOLD_DURATION_MINUTES),
            ]);

            // Invalidate product cache
            $this->productService->invalidateCache($productId);

            Log::info('Hold created successfully', [
                'hold_id' => $hold->id,
                'product_id' => $productId,
                'quantity' => $quantity,
                'expires_at' => $hold->expires_at,
            ]);

            return $hold;
        });
    }

    /**
     * Get a valid hold by ID
     */
    public function getValidHold(int $holdId): ?Hold
    {
        $hold = Hold::with('product')->find($holdId);

        if (!$hold || !$hold->isValid()) {
            return null;
        }

        return $hold;
    }

    /**
     * Release expired holds for a product
     * This is called by a background job
     */
    public function releaseExpiredHolds(): int
    {
        $expiredHolds = Hold::where('status', 'active')
            ->where('expires_at', '<=', now())
            ->get();

        $count = 0;
        $productIds = [];

        foreach ($expiredHolds as $hold) {
            DB::transaction(function () use ($hold, &$productIds) {
                $hold->markAsExpired();
                $productIds[] = $hold->product_id;
            });
            $count++;
        }

        // Invalidate cache for affected products
        foreach (array_unique($productIds) as $productId) {
            $this->productService->invalidateCache($productId);
        }

        if ($count > 0) {
            Log::info('Expired holds released', [
                'count' => $count,
                'product_ids' => array_unique($productIds),
            ]);
        }

        return $count;
    }

    /**
     * Get hold duration in minutes
     */
    public function getHoldDurationMinutes(): int
    {
        return self::HOLD_DURATION_MINUTES;
    }
}
