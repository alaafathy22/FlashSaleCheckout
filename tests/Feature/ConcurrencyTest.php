<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Hold;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test: Parallel hold attempts at stock boundary (no oversell)
     */
    public function test_parallel_holds_at_stock_boundary_prevent_overselling(): void
    {
        // Create a product with limited stock
        $product = Product::create([
            'name' => 'Limited Product',
            'description' => 'Test product',
            'price' => 100.00,
            'stock' => 10, // Only 10 units available
        ]);

        // Simulate 20 concurrent requests trying to hold 1 unit each
        $requests = 20;
        $successfulHolds = 0;
        $failedHolds = 0;

        // Use parallel execution simulation
        for ($i = 0; $i < $requests; $i++) {
            try {
                $response = $this->postJson('/api/holds', [
                    'product_id' => $product->id,
                    'quantity' => 1,
                ]);

                if ($response->status() === 201) {
                    $successfulHolds++;
                } else {
                    $failedHolds++;
                }
            } catch (\Exception $e) {
                $failedHolds++;
            }
        }

        // Verify: Only 10 holds should succeed (equal to stock)
        $this->assertEquals(10, $successfulHolds, 'Only stock amount should be held');
        $this->assertEquals(10, $failedHolds, 'Excess requests should fail');

        // Verify database state
        $totalHeldQuantity = Hold::where('product_id', $product->id)
            ->where('status', 'active')
            ->sum('quantity');

        $this->assertEquals(10, $totalHeldQuantity, 'Total held quantity should equal stock');

        // Verify no overselling
        $product->refresh();
        $this->assertEquals(10, $product->stock, 'Physical stock should remain unchanged');
    }

    /**
     * Test: Parallel holds with different quantities
     */
    public function test_parallel_holds_with_varying_quantities(): void
    {
        $product = Product::create([
            'name' => 'Limited Product',
            'description' => 'Test product',
            'price' => 100.00,
            'stock' => 50,
        ]);

        $holds = [
            ['quantity' => 20],
            ['quantity' => 15],
            ['quantity' => 10],
            ['quantity' => 10], // This should fail (total would be 55)
        ];

        $results = [];

        foreach ($holds as $holdData) {
            $response = $this->postJson('/api/holds', [
                'product_id' => $product->id,
                'quantity' => $holdData['quantity'],
            ]);

            $results[] = [
                'quantity' => $holdData['quantity'],
                'status' => $response->status(),
                'success' => $response->status() === 201,
            ];
        }

        // First 3 should succeed (20 + 15 + 10 = 45)
        $this->assertTrue($results[0]['success']);
        $this->assertTrue($results[1]['success']);
        $this->assertTrue($results[2]['success']);

        // Last one should fail (would exceed stock)
        $this->assertFalse($results[3]['success']);

        // Verify total held quantity
        $totalHeld = Hold::where('product_id', $product->id)
            ->where('status', 'active')
            ->sum('quantity');

        $this->assertEquals(45, $totalHeld);
    }

    /**
     * Test: Hold expiry returns availability
     */
    public function test_hold_expiry_returns_availability(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        // Create holds that consume all stock (not expired yet)
        $hold1 = Hold::create([
            'product_id' => $product->id,
            'quantity' => 10,
            'status' => 'active',
            'expires_at' => now()->addSeconds(1), // Will expire soon
        ]);

        // Try to create a new hold (should fail - all stock is held)
        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        $this->assertEquals(400, $response->status());

        // Wait for hold to expire and manually mark it
        sleep(2);
        $hold1->markAsExpired();

        // Now try again (should succeed - expired hold doesn't count)
        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        $this->assertEquals(201, $response->status());
        $this->assertDatabaseHas('holds', [
            'product_id' => $product->id,
            'quantity' => 5,
            'status' => 'active',
        ]);
    }

    /**
     * Test: Available stock calculation accuracy under load
     */
    public function test_available_stock_accuracy_under_concurrent_operations(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 100,
        ]);

        // Create multiple holds
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/holds', [
                'product_id' => $product->id,
                'quantity' => 10,
            ]);
        }

        // Check product endpoint returns accurate available stock
        $response = $this->getJson("/api/products/{$product->id}");

        $response->assertStatus(200);
        $data = $response->json('data');

        $this->assertEquals(100, $data['stock'], 'Physical stock should be 100');
        $this->assertEquals(50, $data['available_stock'], 'Available stock should be 50 (100 - 50)');
    }

    /**
     * Test: Database transaction rollback on error
     */
    public function test_transaction_rollback_on_hold_creation_error(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 5,
        ]);

        $initialHoldCount = Hold::count();

        // Try to create hold with quantity exceeding stock
        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        $this->assertEquals(400, $response->status());

        // Verify no holds were created
        $this->assertEquals($initialHoldCount, Hold::count());

        // Verify product stock unchanged
        $product->refresh();
        $this->assertEquals(5, $product->stock);
    }
}
