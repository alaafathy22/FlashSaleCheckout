<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateHoldRequest;
use App\Services\HoldService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class HoldController extends Controller
{
    public function __construct(
        private HoldService $holdService
    ) {}

    /**
     * Create a temporary hold on product stock
     */
    public function store(CreateHoldRequest $request): JsonResponse
    {
        try {
            $hold = $this->holdService->createHold(
                $request->validated('product_id'),
                $request->validated('quantity')
            );

            return response()->json([
                'data' => [
                    'hold_id' => $hold->id,
                    'product_id' => $hold->product_id,
                    'quantity' => $hold->quantity,
                    'expires_at' => $hold->expires_at->toIso8601String(),
                ],
            ], 201);
        } catch (\Exception $e) {
            Log::error('Failed to create hold', [
                'product_id' => $request->validated('product_id'),
                'quantity' => $request->validated('quantity'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to create hold',
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
