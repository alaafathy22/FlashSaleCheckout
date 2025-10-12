<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentWebhookRequest;
use App\Services\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private PaymentWebhookService $webhookService
    ) {}

    /**
     * Handle payment webhook with idempotency
     */
    public function handle(PaymentWebhookRequest $request): JsonResponse
    {
        try {
            $result = $this->webhookService->processWebhook(
                $request->validated('idempotency_key'),
                $request->validated('order_id'),
                $request->validated('status'),
                $request->validated('payload')
            );

            return response()->json([
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to process payment webhook', [
                'idempotency_key' => $request->validated('idempotency_key'),
                'order_id' => $request->validated('order_id'),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'Failed to process payment webhook',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
