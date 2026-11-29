<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Product;
use App\Services\ProductImport;
use App\Support\ModuleAccess;
use App\Support\ProductClassification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:Available,Low Stock,Out of Stock,Price pending'],
            'added' => ['nullable', 'in:recent'],
            'product_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = isset($filters['product_id'])
            ? $this->editableProducts()->whereKey($filters['product_id'])
            : Product::query();
        $query->matchingSearch($filters['search'] ?? null);

        if (! empty($filters['category'])) {
            $query->whereAny(['category', 'category_group'], $filters['category']);
        }

        if (! empty($filters['brand'])) {
            if ($filters['brand'] === 'N/A') {
                $query->where(function ($query) {
                    $query->whereNull('brand')->orWhere('brand', '');
                });
            } else {
                $query->where('brand', $filters['brand']);
            }
        }

        if (($filters['status'] ?? null) === 'Price pending') {
            $query->where('price_pending', true)->where('price', '<=', 0);
        } elseif (($filters['status'] ?? null) === 'Out of Stock') {
            $query->sellable()->where('stock', '<=', 0);
        } elseif (($filters['status'] ?? null) === 'Low Stock') {
            $query->sellable()->where('stock', '>', 0)->whereRaw('stock <= reorder_threshold');
        } elseif (($filters['status'] ?? null) === 'Available') {
            $query->sellable()->whereRaw('stock > reorder_threshold');
        }

        if (($filters['added'] ?? null) === 'recent') {
            $query->where('created_at', '>=', now()->subDays(7))->latest()->orderByDesc('id');
        } else {
            $query->orderBy('name');
        }

        $products = $query->paginate(15)->withQueryString();

        $categoryGroups = config('product_categories');
        $structuredCategories = collect($categoryGroups)->flatMap(fn ($options) => array_keys($options))
            ->concat(array_keys($categoryGroups));
        $filterCategories = Product::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->concat(Product::whereNotNull('category_group')->distinct()->pluck('category_group'))
            ->unique()->sort()->values();
        $filterBrands = Product::query()
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->distinct()
            ->orderBy('brand')
            ->pluck('brand');

        if (Product::whereNull('brand')->orWhere('brand', '')->exists()) {
            $filterBrands->push('N/A');
        }

        $editingId = filter_var($request->old('id'), FILTER_VALIDATE_INT);

        return response()->view('admin.product-management', [
            'products' => $products,
            'editingProduct' => $editingId ? $this->editableProducts()->find($editingId) : null,
            'filterCategories' => $filterCategories,
            'categoryGroups' => $categoryGroups,
            'standaloneCategories' => $filterCategories->concat(['Wire'])->unique()->sort()
                ->diff($structuredCategories)->reject(fn ($category) => $category === 'Consumables'),
            'filterBrands' => $filterBrands->sort()->values(),
            'totalProducts' => Product::count(),
        ])
            ->header('Cache-Control', 'no-store, private');
    }

    private function editableProducts(): Builder
    {
        return Product::query()->withTrashed(ModuleAccess::allowsRoute('admin', 'inventory.management'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id' => 'nullable|integer|exists:products,id',
            'name' => 'required|string|max:255',
            ...ProductClassification::rules($request->input('category_group'), $request->input('category')),
            'brand' => 'nullable|string|max:255',
            'stock' => 'required_without:stock_boxes|nullable|numeric|min:0',
            'stock_boxes' => 'sometimes|required|integer|min:0',
            'original_stock_boxes' => 'sometimes|required|integer|min:0',
            'reorder_threshold' => 'nullable|integer|min:0|max:1000000',
            'stock_unit' => 'required|string|max:50',
            'price' => 'required|numeric|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:'.Product::MAX_IMAGE_SIZE_KB,
        ]);

        $data['category_group'] ??= null;
        $data['size'] ??= null;
        $data['name'] = ProductClassification::displayName($data['name'], $data['size']);
        if (mb_strlen($data['name']) > 255) {
            throw ValidationException::withMessages(['name' => 'The product name and size together must be 255 characters or fewer.']);
        }

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('products', 'public');
            if (! $data['image_path']) {
                throw ValidationException::withMessages(['image' => 'The image could not be saved. Please try again.']);
            }
        }

        try {
            [$oldImage, $archivedId] = DB::transaction(function () use ($data, $request) {
                $product = isset($data['id']) ? $this->editableProducts()->lockForUpdate()->findOrFail($data['id']) : new Product;
                $oldImage = $product->hasBundledImage() ? null : $product->image_path;

                $data['stock'] = $this->stockForSave($product, $request, $data);
                unset($data['id'], $data['image'], $data['stock_boxes'], $data['original_stock_boxes']);
                $data['reorder_threshold'] = (int) ($data['reorder_threshold'] ?? $product->reorder_threshold ?? 5);
                $data['status'] = $data['stock'] <= 0 ? 'Out of Stock' : ($data['stock'] <= $data['reorder_threshold'] ? 'Low Stock' : 'Available');
                $product->fill($data)->save();

                return [$oldImage, $product->trashed() ? $product->id : null];
            });
        } catch (\Throwable $exception) {
            if (isset($data['image_path'])) {
                Storage::disk('public')->delete($data['image_path']);
            }
            throw $exception;
        }

        if (isset($data['image_path']) && $oldImage) {
            Storage::disk('public')->delete($oldImage);
        }

        $destination = $archivedId === null
            ? route('product.management')
            : route('product.management', ['product_id' => $archivedId]).'#productTable';

        return redirect()->to($destination)->with(
            'success',
            'Product saved successfully.'
        );
    }

    private function stockForSave(Product $product, Request $request, array $data): int|float|string
    {
        $currentBoxes = $product->boxesInStock();
        if ($currentBoxes === null) {
            $request->validate(['stock_boxes' => ['prohibited']]);

            return $data['stock'];
        }

        $request->validate([
            'stock_unit' => [Rule::in([$product->stock_unit])],
        ], ['stock_unit.in' => 'Keep the existing selling unit for a boxed product.']);

        if (! isset($data['stock_boxes'])) {
            return $request->validate(['stock' => ['required', 'integer', 'min:0', 'max:2147483647']])['stock'];
        }

        $unitsPerBox = (int) $product->units_per_box;
        $boxes = (int) $data['stock_boxes'];
        $maxBoxes = intdiv(2_147_483_647, $unitsPerBox);
        if ($boxes > $maxBoxes) {
            throw ValidationException::withMessages(['stock_boxes' => "Enter {$maxBoxes} boxes or fewer."]);
        }

        if (isset($data['original_stock_boxes'])) {
            $originalBoxes = (int) $data['original_stock_boxes'];
            if ($boxes === $originalBoxes || $boxes === $currentBoxes) {
                return (int) $product->stock;
            }
            if ($originalBoxes !== $currentBoxes) {
                throw ValidationException::withMessages([
                    'original_stock_boxes' => 'Stock changed while you were editing. Review the current box count before saving.',
                ]);
            }
        }

        // Adjust whole boxes while retaining the weight already sold from the open box.
        $soldFromOpenBox = $currentBoxes * $unitsPerBox - (int) $product->stock;

        return max(0, $boxes * $unitsPerBox - $soldFromOpenBox);
    }

    public function import(Request $request, ProductImport $import)
    {
        $data = $request->validateWithBag('productImport', [
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'extensions:csv,txt,xlsx,xls', 'max:10240'],
        ], [
            'file.mimes' => 'Choose a CSV or Excel (.xlsx or .xls) file.',
            'file.extensions' => 'Choose a CSV or Excel (.xlsx or .xls) file.',
        ]);

        $products = $import->read($data['file']);

        DB::transaction(function () use ($products) {
            foreach ($products as $product) {
                Product::create($product);
            }
        });

        return redirect()->route('product.management', ['added' => 'recent'])
            ->with('success', 'Imported '.count($products).' '.str('product')->plural(count($products)).'.');
    }

    public function destroy($id)
    {
        $product = DB::transaction(function () use ($id) {
            $product = Product::lockForUpdate()->findOrFail($id);
            if (OrderItem::onOpenOrders()->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['delete' => 'This product is on an open order and cannot be deleted.']);
            }
            $product->forceDelete();

            return $product;
        });
        if ($product->image_path && ! $product->hasBundledImage()) {
            Storage::disk('public')->delete($product->image_path);
        }

        return back()->with(
            'success',
            'Product deleted successfully.'
        );
    }
}
