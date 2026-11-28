<?php

namespace App\Http\Controllers;

use App\Models\Consumable;
use App\Models\Product;
use App\Support\ModuleAccess;
use App\Support\SearchTerms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductSuggestionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $storefront = $request->routeIs('storefront.product-suggestions');
        if ($storefront && $request->user('customer')) {
            abort_unless(ModuleAccess::allows('customer', 'order'), 403);
        }

        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:255']]);
        $search = $data['search'];
        $posCatalog = $request->routeIs('pos.product-suggestions');
        $orderCatalog = $storefront || $posCatalog || $request->routeIs('customer.order.product-suggestions');
        $products = Product::matchingSearch($search)->when($posCatalog, fn ($query) => $query->sellable())
            ->select('name', 'category')->distinct()->orderBy('name')->limit(8)->get()->toBase();

        if ($orderCatalog) {
            $consumables = SearchTerms::apply(Consumable::where('is_active', true), $search, ['name', 'category'])
                ->select('name', 'category')->distinct()->orderBy('name')->limit(8)->get();
            $products = $products->concat($consumables);
        }

        return response()->json([
            'items' => $products->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->unique('name')->take(8)
                ->map(fn ($item) => ['name' => $item->name, 'category' => $item->category])->values(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
