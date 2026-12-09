<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Request;

class DuplicateProductsController extends Controller
{
    public function index(): JsonResponse
    {
        $duplicateGroups = Product::query()
            ->select('name', 'supplier_id')
            ->selectRaw('COUNT(*) as products_count')
            ->groupBy('name', 'supplier_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('name')
            ->get();

        if ($duplicateGroups->isEmpty()) {
            return response()->json([
                'success' => true,
                'groups' => [],
                'total_groups' => 0,
                'total_products' => 0,
            ]);
        }

        $products = Product::query()
            ->with('supplier:id,name')
            ->withCount('sales')
            ->where(function ($query) use ($duplicateGroups) {
                foreach ($duplicateGroups as $group) {
                    $query->orWhere(function ($subQuery) use ($group) {
                        $subQuery->where('name', $group->name);

                        if ($group->supplier_id === null) {
                            $subQuery->whereNull('supplier_id');
                        } else {
                            $subQuery->where('supplier_id', $group->supplier_id);
                        }
                    });
                }
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $groups = $duplicateGroups->map(function ($group) use ($products) {
            $groupProducts = $products->filter(function ($product) use ($group) {
                return $product->name === $group->name
                    && $product->supplier_id == $group->supplier_id;
            })->values();

            return [
                'name' => $group->name,
                'supplier_id' => $group->supplier_id,
                'supplier_name' => $groupProducts->first()?->supplier?->name
                        ?? 'Поставщик не указан',
                'products_count' => $groupProducts->count(),
                'products' => $groupProducts->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'description' => $product->description,
                    'price' => $product->price,
                    'count' => $product->count,
                    'supplier_id' => $product->supplier_id,
                    'supplier_name' => $product->supplier?->name
                            ?? 'Поставщик не указан',
                    'sales_count' => (int) $product->sales_count,
                ])->values(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'groups' => $groups,
            'total_groups' => $groups->count(),
            'total_products' => $groups->sum('products_count'),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        // Удаление доступно только пользователям с ролью от 3
        if (($request->user()?->role ?? 0) < 3) {
            return response()->json([
                'success' => false,
                    'message' => 'Недостаточно прав для удаления товара.',
            ], 403);
        }

        $product = Product::findOrFail($id);

        // Запрещаем удаление, если товар используется хотя бы в одной сделке
        if ($product->sales()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Нельзя удалить товар: он используется в сделках.',
            ], 422);
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Товар успешно удалён.',
            'product_id' => $product->id,
        ]);
    }
}
