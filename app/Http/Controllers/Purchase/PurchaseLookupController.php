<?php

namespace App\Http\Controllers\Purchase;

use App\Http\Controllers\Controller;
use App\Models\Catalog\Product;
use App\Models\Contact\Contact;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseLookupController extends Controller
{
    public function suppliers(Request $request): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword', ''));
        $user = $request->user();
        $projectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));

        $suppliers = Contact::query()
            ->where('project_id', $projectId)
            ->where('role_user', 'supplier')
            ->when($keyword !== '', function ($q) use ($keyword) {
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('name', 'LIKE', "%{$keyword}%")
                        ->orWhere('phone', 'LIKE', "%{$keyword}%");
                });
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'phone', 'address']);

        return response()->json($suppliers->map(fn($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'phone' => $s->phone,
            'address' => $s->address,
            'title' => trim($s->name . ($s->phone ? ' - ' . $s->phone : '')),
        ]));
    }

    public function products(Request $request, StockService $stockService): JsonResponse
    {
        $keyword = trim((string) $request->input('keyword', ''));
        if (mb_strlen($keyword) < 2) {
            return response()->json([]);
        }

        $user = $request->user();
        $storeId = (int) ($user->store_id ?? 0);
        $projectId = (int) ($user->project_id ?: ($user->store?->project_id ?? 0));
        $isBranchStaff = in_array($user->role_user, ['adminbranch', 'cashier'], true);
        $warehouseId = $isBranchStaff ? 0 : (int) $request->input('warehouse_id', 0);
        $today = now('Asia/Jakarta')->toDateString();

        $query = Product::query()
            ->forProject($projectId)
            ->where(function ($q) use ($keyword) {
                $q->where('code', 'LIKE', "%{$keyword}%")
                    ->orWhere('name', 'LIKE', "%{$keyword}%");
            });

        if (in_array($user->role_user, ['admin', 'adminbranch'], true)) {
            $query->where('store_id', $storeId)
                ->where('archive', 'N');
        }

        $products = $query
            ->orderByRaw("CASE WHEN category = 'Florean Regular' THEN 0 WHEN category IN ('Produk Grosir Bibit', 'Grosir Bibit') THEN 1 ELSE 2 END ASC")
            ->get(['id', 'code', 'name', 'type', 'unit', 'price_buy', 'price_sell', 'monitoring_stock']);

        return response()->json($products->map(function ($product) use ($stockService, $warehouseId, $storeId, $today) {
            return [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'type' => $product->type,
                'unit' => $product->unit ?? 'Pcs',
                'price_buy' => (int) $product->price_buy,
                'price_sell' => (int) $product->price_sell,
                'monitoring_stock' => (int) ($product->monitoring_stock ?? 1),
                'stock' => $stockService->getEffectiveStock($product->id, $warehouseId, $storeId, $today),
            ];
        }));
    }
}
