<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use App\Services\ProductionOrderService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MesController extends Controller
{
    // Fabrikanın üretmesi gereken açık emirler
    public function index(): JsonResponse
    {
        $orders = ProductionOrder::with('variant.material')
            ->where('status', 'open')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $orders->map(fn (ProductionOrder $order) => [
                'number' => $order->number,
                'sku' => $order->variant->sku,
                'product_name' => "{$order->variant->material->name} {$order->variant->size} {$order->variant->color}",
                'quantity' => $order->quantity,
                'due_date' => $order->due_date->toDateString(),
            ]),
        ]);
    }

    public function complete(Request $request, ProductionOrder $order, ProductionOrderService $service): JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1']]);

        try {
            $order = $service->complete($order, (int) $data['quantity']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'number' => $order->number,
            'status' => $order->status,
            'completed_quantity' => $order->completed_quantity,
        ]);
    }
}
