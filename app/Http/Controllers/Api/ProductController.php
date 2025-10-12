<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function __construct(
        private ProductService $productService
    ) {}

    /**
     * Get product details with accurate available stock
     */
    public function show(int $id): JsonResponse
    {
        try {
            $product = $this->productService->getProductWithAvailableStock($id);

            if (!$product) {
                return response()->json([
                    'error' => 'Product not found',
                ], 404);
            }

            return response()->json([
                'data' => $product,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to fetch product',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
