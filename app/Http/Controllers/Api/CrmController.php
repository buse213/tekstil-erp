<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MaterialVariant;
use App\Models\Partner;
use App\Models\SalesOrder;
use App\Services\SalesOrderService;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CrmController extends Controller
{
    // CRM'in teklif ekranında göstereceği satılabilir ürünler
    public function products(): JsonResponse
    {
        $variants = MaterialVariant::with('material')
            ->where('is_active', true)
            ->whereHas('material', fn ($query) => $query->where('is_active', true))
            ->orderBy('sku')
            ->get();

        return response()->json([
            'data' => $variants->map(fn (MaterialVariant $variant) => [
                'sku' => $variant->sku,
                'name' => "{$variant->material->name} {$variant->size} {$variant->color}",
                'price' => $variant->material->sale_price, // KDV hariç
            ]),
        ]);
    }

    public function store(Request $request, SalesOrderService $service): JsonResponse
    {
        $data = $request->validate([
            'external_ref' => ['required', 'string', 'max:30'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.tax_number' => ['required', 'regex:/^\d{10,11}$/'],
            'customer.city' => ['nullable', 'string', 'max:50'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.sku' => ['required', Rule::exists('material_variants', 'sku')->where('is_active', true)],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0.01'],
        ], [
            'items.*.sku.exists' => 'ERP\'de aktif olmayan veya bulunmayan SKU: :input',
        ]);

        // Aynı teklif tekrar gelirse yeni sipariş açma, eskisini döndür.
        if ($existing = SalesOrder::where('external_ref', $data['external_ref'])->first()) {
            return response()->json(['number' => $existing->number]);
        }

        try {
            $order = DB::transaction(function () use ($data, $service) {
                $variantIds = MaterialVariant::whereIn('sku', array_column($data['items'], 'sku'))->pluck('id', 'sku');

                $lines = array_map(fn (array $item) => [
                    'material_variant_id' => $variantIds[$item['sku']],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ], array_values($data['items']));

                return $service->create($this->customer($data['customer']), $lines, $data['external_ref']);
            });
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (UniqueConstraintViolationException $e) {
            // Aynı anda gelen iki istekten ikincisi buraya düşer.
            $order = SalesOrder::where('external_ref', $data['external_ref'])->first() ?? throw $e;
        }

        return response()->json(['number' => $order->number], 201);
    }

    // Müşteriyi vergi no ile bul, yoksa aç.
    private function customer(array $data): Partner
    {
        $partner = Partner::firstOrCreate(
            ['tax_number' => $data['tax_number']],
            [
                'code' => 'CRM-'.$data['tax_number'],
                'name' => $data['name'],
                'city' => $data['city'] ?? null,
                'is_customer' => true,
                'is_active' => true,
            ],
        );

        if (! $partner->is_active) {
            throw new DomainException("{$partner->name} ERP'de pasif.");
        }

        // Satıcı olarak kayıtlı firma artık müşteri de olabilir.
        if (! $partner->is_customer) {
            $partner->update(['is_customer' => true]);
        }

        return $partner;
    }
}
