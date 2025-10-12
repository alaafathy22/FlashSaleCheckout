<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ProductService
{
    private const CACHE_TTL = 60; // 1 minute
    private const CACHE_PREFIX = 'product:';

    /**
     * Get product with caching
     */
    public function getProduct(int $productId): ?Product
    {
        return Cache::remember(
            $this->getCacheKey($productId),
            self::CACHE_TTL,
            fn() => Product::find($productId)
        );
    }

    /**
     * Get product with accurate available stock
     * This uses database query to ensure accuracy under high concurrency
     */
    public function getProductWithAvailableStock(int $productId): ?array
    {
        $product = $this->getProduct($productId);
        
        if (!$product) {
            return null;
        }

        // Calculate held quantity with a fresh database query
        $heldQuantity = \DB::table('holds')
            ->where('product_id', $productId)
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->sum('quantity');

        $availableStock = max(0, $product->stock - $heldQuantity);

        Log::info('Product stock calculated', [
            'product_id' => $productId,
            'physical_stock' => $product->stock,
            'held_quantity' => $heldQuantity,
            'available_stock' => $availableStock,
        ]);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'price' => $product->price,
            'stock' => $product->stock,
            'available_stock' => $availableStock,
        ];
    }

    /**
     * Invalidate product cache
     */
    public function invalidateCache(int $productId): void
    {
        Cache::forget($this->getCacheKey($productId));
    }

    /**
     * Get cache key for product
     */
    private function getCacheKey(int $productId): string
    {
        return self::CACHE_PREFIX . $productId;
    }
}
