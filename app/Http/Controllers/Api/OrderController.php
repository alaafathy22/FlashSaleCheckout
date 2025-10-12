<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateOrderRequest;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orderService
    ) {}

    /**
     * Create an order from a valid hold
     */
    public function store(CreateOrderRequest $request): JsonResponse
    {
        try {
            $order = $this->orderService->createOrderFromHold(
                $request->validated('hold_id')
            );

            return response()->json([
                'data' => [
                    'order_id' => $order->id,
                    'product_id' => $order->product_id,
                    'quantity' => $order->quantity,
                    'unit_price' => $order->unit_price,
                    'total_price' => $order->total_price,
                    'status' => $order->status,
                    'created_at' => $order->created_at->toIso8601String(),
                ],
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create order', [
                'hold_id' => $request->validated('hold_id'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to create order',
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get order details
     */
    public function show(int $id): JsonResponse
    {
        try {
            $order = $this->orderService->getOrder($id);

            if (!$order) {
                return response()->json([
                    'error' => 'Order not found',
                ], 404);
            }

            return response()->json([
                'data' => [
                    'order_id' => $order->id,
                    'product_id' => $order->product_id,
                    'quantity' => $order->quantity,
                    'unit_price' => $order->unit_price,
                    'total_price' => $order->total_price,
                    'status' => $order->status,
                    'created_at' => $order->created_at->toIso8601String(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch order',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
