<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test: Complete order flow - hold to checkout to payment
     */
    public function test_complete_order_flow_from_hold_to_payment(): void
    {
        // Create product
        $product = Product::create([
            'name' => 'iPhone 15 Pro',
            'description' => 'Latest iPhone',
            'price' => 999.99,
            'stock' => 50,
        ]);

        // Step 1: Get product info
        $productResponse = $this->getJson("/api/products/{$product->id}");
        $productResponse->assertStatus(200);
        $productData = $productResponse->json('data');
        $this->assertEquals(50, $productData['available_stock']);

        // Step 2: Create hold
        $holdResponse = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
        $holdResponse->assertStatus(201);
        $holdData = $holdResponse->json('data');
        $holdId = $holdData['hold_id'];

        // Step 3: Verify available stock reduced
        $productResponse = $this->getJson("/api/products/{$product->id}");
        $productData = $productResponse->json('data');
        $this->assertEquals(48, $productData['available_stock']);

        // Step 4: Create order from hold
        $orderResponse = $this->postJson('/api/orders', [
            'hold_id' => $holdId,
        ]);
        $orderResponse->assertStatus(201);
        $orderData = $orderResponse->json('data');
        $this->assertEquals('pending', $orderData['status']);
        $orderId = $orderData['order_id'];

        // Step 5: Verify hold is consumed
        $this->assertDatabaseHas('holds', [
            'id' => $holdId,
            'status' => 'consumed',
        ]);

        // Step 6: Process successful payment
        $webhookResponse = $this->postJson('/api/payments/webhook', [
            'idempotency_key' => 'payment-' . uniqid(),
            'order_id' => $orderId,
            'status' => 'success',
        ]);
        $webhookResponse->assertStatus(200);

        // Step 7: Verify order is paid and stock is reduced
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => 'paid',
        ]);

        $product->refresh();
        $this->assertEquals(48, $product->stock);
    }

    /**
     * Test: Cannot create order with expired hold
     */
    public function test_cannot_create_order_with_expired_hold(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 2,
            'status' => 'active',
            'expires_at' => now()->subMinute(), // Expired
        ]);

        $response = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'error' => 'Failed to create order',
        ]);
    }

    /**
     * Test: Cannot use same hold twice
     */
    public function test_cannot_use_same_hold_twice(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 2,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        // First order succeeds
        $response1 = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);
        $response1->assertStatus(201);

        // Second attempt fails
        $response2 = $this->postJson('/api/orders', [
            'hold_id' => $hold->id,
        ]);
        $response2->assertStatus(400);
    }

    /**
     * Test: Get order details
     */
    public function test_get_order_details(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 3,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        $order = Order::create([
            'product_id' => $product->id,
            'hold_id' => $hold->id,
            'quantity' => 3,
            'unit_price' => 100.00,
            'total_price' => 300.00,
            'status' => 'pending',
        ]);

        $response = $this->getJson("/api/orders/{$order->id}");

        $response->assertStatus(200);
        $response->assertJson([
            'data' => [
                'order_id' => $order->id,
                'product_id' => $product->id,
                'quantity' => 3,
                'total_price' => '300.00',
                'status' => 'pending',
            ],
        ]);
    }

    /**
     * Test: Cannot create hold with invalid product
     */
    public function test_cannot_create_hold_with_invalid_product(): void
    {
        $response = $this->postJson('/api/holds', [
            'product_id' => 99999,
            'quantity' => 1,
        ]);

        $response->assertStatus(422);
    }

    /**
     * Test: Cannot create hold with zero or negative quantity
     */
    public function test_cannot_create_hold_with_invalid_quantity(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 0,
        ]);

        $response->assertStatus(422);

        $response = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => -5,
        ]);

        $response->assertStatus(422);
    }
}
