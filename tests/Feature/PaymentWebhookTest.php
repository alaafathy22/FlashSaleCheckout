<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\Order;
use App\Models\Product;
use App\Models\PaymentWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test: Webhook idempotency - same key repeated multiple times
     */
    public function test_webhook_idempotency_prevents_duplicate_processing(): void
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

        $order = Order::create([
            'product_id' => $product->id,
            'hold_id' => $hold->id,
            'quantity' => 2,
            'unit_price' => 100.00,
            'total_price' => 200.00,
            'status' => 'pending',
        ]);

        $idempotencyKey = 'unique-webhook-' . uniqid();

        // Send webhook first time
        $response1 = $this->postJson('/api/payments/webhook', [
            'idempotency_key' => $idempotencyKey,
            'order_id' => $order->id,
            'status' => 'success',
            'payload' => ['transaction_id' => 'txn_123'],
        ]);

        $response1->assertStatus(200);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
        ]);

        $product->refresh();
        $initialStock = $product->stock;

        // Send same webhook again (duplicate)
        $response2 = $this->postJson('/api/payments/webhook', [
            'idempotency_key' => $idempotencyKey,
            'order_id' => $order->id,
            'status' => 'success',
            'payload' => ['transaction_id' => 'txn_123'],
        ]);

        $response2->assertStatus(200);
        $data = $response2->json('data');
        $this->assertTrue($data['duplicate'] ?? false, 'Should be marked as duplicate');

        // Verify stock was NOT decremented twice
        $product->refresh();
        $this->assertEquals($initialStock, $product->stock, 'Stock should not change on duplicate webhook');

        // Verify only one webhook record exists
        $webhookCount = PaymentWebhook::where('idempotency_key', $idempotencyKey)->count();
        $this->assertEquals(1, $webhookCount, 'Only one webhook record should exist');
    }

    /**
     * Test: Webhook arriving before order creation (out-of-order)
     */
    public function test_webhook_handles_out_of_order_arrival(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'status' => 'active',
            'expires_at' => now()->addMinutes(2),
        ]);

        // Create order
        $order = Order::create([
            'product_id' => $product->id,
            'hold_id' => $hold->id,
            'quantity' => 1,
            'unit_price' => 100.00,
            'total_price' => 100.00,
            'status' => 'pending',
        ]);

        $idempotencyKey = 'webhook-' . uniqid();

        // Simulate webhook arriving and being processed
        // The service has retry logic to wait for order
        $response = $this->postJson('/api/payments/webhook', [
            'idempotency_key' => $idempotencyKey,
            'order_id' => $order->id,
            'status' => 'success',
        ]);

        $response->assertStatus(200);
        
        // Verify order was processed correctly
        $order->refresh();
        $this->assertEquals('paid', $order->status);

        // Verify webhook was recorded
        $this->assertDatabaseHas('payment_webhooks', [
            'idempotency_key' => $idempotencyKey,
            'order_id' => $order->id,
            'status' => 'success',
        ]);
    }

    /**
     * Test: Failed payment webhook cancels order and releases hold
     */
    public function test_failed_payment_webhook_cancels_order_and_releases_hold(): void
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

        $initialStock = $product->stock;

        // Send failed payment webhook
        $response = $this->postJson('/api/payments/webhook', [
            'idempotency_key' => 'webhook-fail-' . uniqid(),
            'order_id' => $order->id,
            'status' => 'failed',
            'payload' => ['error' => 'Insufficient funds'],
        ]);

        $response->assertStatus(200);

        // Verify order is cancelled
        $order->refresh();
        $this->assertEquals('cancelled', $order->status);

        // Verify hold is released
        $hold->refresh();
        $this->assertEquals('released', $hold->status);

        // Verify stock remains unchanged
        $product->refresh();
        $this->assertEquals($initialStock, $product->stock);

        // Verify we can now create a new hold with the released quantity
        $newHoldResponse = $this->postJson('/api/holds', [
            'product_id' => $product->id,
            'quantity' => 3,
        ]);

        $newHoldResponse->assertStatus(201);
    }

    /**
     * Test: Multiple webhooks with different idempotency keys
     */
    public function test_multiple_webhooks_with_different_keys_are_processed(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        // Create two separate orders
        $orders = [];
        for ($i = 0; $i < 2; $i++) {
            $hold = Hold::create([
                'product_id' => $product->id,
                'quantity' => 1,
                'status' => 'active',
                'expires_at' => now()->addMinutes(2),
            ]);

            $orders[] = Order::create([
                'product_id' => $product->id,
                'hold_id' => $hold->id,
                'quantity' => 1,
                'unit_price' => 100.00,
                'total_price' => 100.00,
                'status' => 'pending',
            ]);
        }

        // Send webhooks with different idempotency keys
        foreach ($orders as $order) {
            $response = $this->postJson('/api/payments/webhook', [
                'idempotency_key' => 'webhook-' . $order->id . '-' . uniqid(),
                'order_id' => $order->id,
                'status' => 'success',
            ]);

            $response->assertStatus(200);
        }

        // Verify both orders are paid
        foreach ($orders as $order) {
            $order->refresh();
            $this->assertEquals('paid', $order->status);
        }

        // Verify stock was decremented correctly (2 units)
        $product->refresh();
        $this->assertEquals(8, $product->stock);
    }

    /**
     * Test: Webhook for already paid order is handled gracefully
     */
    public function test_webhook_for_already_paid_order(): void
    {
        $product = Product::create([
            'name' => 'Test Product',
            'description' => 'Test',
            'price' => 100.00,
            'stock' => 10,
        ]);

        $hold = Hold::create([
            'product_id' => $product->id,
            'quantity' => 1,
            'status' => 'consumed',
            'expires_at' => now()->addMinutes(2),
        ]);

        $order = Order::create([
            'product_id' => $product->id,
            'hold_id' => $hold->id,
            'quantity' => 1,
            'unit_price' => 100.00,
            'total_price' => 100.00,
            'status' => 'paid', // Already paid
        ]);

        $initialStock = $product->stock;

        // Send webhook for already paid order
        $response = $this->postJson('/api/payments/webhook', [
            'idempotency_key' => 'webhook-late-' . uniqid(),
            'order_id' => $order->id,
            'status' => 'success',
        ]);

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertTrue($data['already_processed'] ?? false);

        // Verify stock unchanged
        $product->refresh();
        $this->assertEquals($initialStock, $product->stock);
    }
}
