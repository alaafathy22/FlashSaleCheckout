<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test: Get product with available stock
     */
    public function test_get_product_with_available_stock(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test description',
            'price' => 99.99,
            'stock' => 100,
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'id' => $product->id,
                'name' => 'Test Product',
                'description' => 'Test description',
                'price' => '99.99',
                'stock' => 100,
                'available_stock' => 100,
            ],
        ]);
    }

    /**
     * Test: Product available stock calculation with active holds
     */
    public function test_product_available_stock_with_active_holds(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 99.99,
            'stock' => 100,
        ]);

        // Create active holds
        Hold::create([
            'product_id' => $product->id,
            'quantity' => 20,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        Hold::create([
            'product_id' => $product->id,
            'quantity' => 15,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertEquals(100, $data['stock']);
        $this->assertEquals(65, $data['available_stock']); // 100 - 35
    }

    /**
     * Test: Product available stock ignores expired holds
     */
    public function test_product_available_stock_ignores_expired_holds(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 99.99,
            'stock' => 100,
        ]);

        // Create expired hold
        Hold::create([
            'product_id' => $product->id,
            'quantity' => 30,
            'status' => 'active',
            'expires_at' => now()->subMinute(),
        ]);

        // Create active hold
        Hold::create([
            'product_id' => $product->id,
            'quantity' => 10,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200);
        $data = $response->json('data');

        // Should only count active, non-expired hold
        $this->assertEquals(90, $data['available_stock']); // 100 - 10
    }

    /**
     * Test: Product available stock ignores consumed holds
     */
    public function test_product_available_stock_ignores_consumed_holds(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 99.99,
            'stock' => 100,
        ]);

        // Create consumed hold
        Hold::create([
            'product_id' => $product->id,
            'quantity' => 25,
            'status' => 'consumed',
            'expires_at' => now()->addMinutes(2),
        ]);

        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertEquals(100, $data['available_stock']); // Should not count consumed
    }

    /**
     * Test: Product not found
     */
    public function test_product_not_found_returns_404(): void
    {
        $response = $this->getJson('/api/products/99999');

        $response->assertStatus(404);
        $response->assertJson([
            'error' => 'Product not found',
        ]);
    }

    /**
     * Test: Product caching
     */
    public function test_product_caching_improves_performance(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 99.99,
            'stock' => 100,
        ]);

        // Clear cache
        Cache::flush();

        // First request - should hit database
        $response1 = $this->getJson("/api/products/{$product->id}");
        $response1->assertStatus(200);

        // Second request - should use cache
        $response2 = $this->getJson("/api/products/{$product->id}");
        $response2->assertStatus(200);

        // Both should return same data
        $this->assertEquals(
            $response1->json('data'),
            $response2->json('data')
        );
    }
}
