<?php

namespace App\Http\Controllers;

use App\Models\OrderItem;
use App\Models\Product;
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
            'status' => ['nullable', 'in:Available,Low Stock,Out of Stock'],
        ]);

        $query = Product::query();

        if (! empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['category'])) {
            $query->where('category', $filters['category']);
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

        if (($filters['status'] ?? null) === 'Out of Stock') {
            $query->where('stock', '<=', 0);
        } elseif (($filters['status'] ?? null) === 'Low Stock') {
            $query->where('stock', '>', 0)->whereRaw('stock <= reorder_threshold');
        } elseif (($filters['status'] ?? null) === 'Available') {
            $query->whereRaw('stock > reorder_threshold');
        }

        $products = $query->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $filterCategories = Product::query()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');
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
            'editingProduct' => $editingId ? Product::find($editingId) : null,
            'filterCategories' => collect(['Tools', 'Electrical', 'Hardware', 'Paint', 'Pipes', 'Construction Materials'])
                ->merge($filterCategories)
                ->filter()
                ->unique()
                ->sort()
                ->values(),
            'filterBrands' => $filterBrands->sort()->values(),
            'totalProducts' => Product::count(),
        ])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id' => 'nullable|integer|exists:products,id',
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'brand' => 'nullable|string|max:255',
            'stock' => 'required_without:stock_boxes|nullable|numeric|min:0',
            'stock_boxes' => 'sometimes|required|integer|min:0',
            'original_stock_boxes' => 'sometimes|required|integer|min:0',
            'reorder_threshold' => 'nullable|integer|min:0|max:1000000',
            'stock_unit' => 'required|string|max:50',
            'price' => 'required|numeric|min:0',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:'.Product::MAX_IMAGE_SIZE_KB,
        ]);

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('products', 'public');
            if (! $data['image_path']) {
                throw ValidationException::withMessages(['image' => 'The image could not be saved. Please try again.']);
            }
        }

        try {
            $oldImage = DB::transaction(function () use ($data, $request) {
                $product = isset($data['id']) ? Product::lockForUpdate()->findOrFail($data['id']) : new Product;
                $oldImage = $product->hasBundledImage() ? null : $product->image_path;

                $data['stock'] = $this->stockForSave($product, $request, $data);
                unset($data['id'], $data['image'], $data['stock_boxes'], $data['original_stock_boxes']);
                $data['reorder_threshold'] = (int) ($data['reorder_threshold'] ?? $product->reorder_threshold ?? 5);
                $data['status'] = $data['stock'] <= 0 ? 'Out of Stock' : ($data['stock'] <= $data['reorder_threshold'] ? 'Low Stock' : 'Available');
                $product->fill($data)->save();

                return $oldImage;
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

        return redirect()->route('product.management')->with(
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

    public function importCsv(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'The CSV file could not be read.']);
        }

        $headers = array_map(
            fn ($header) => strtolower(trim(ltrim((string) $header, "\xEF\xBB\xBF"))),
            fgetcsv($handle) ?: []
        );
        $required = ['name', 'category', 'stock', 'stock_unit', 'price'];
        if (array_diff($required, $headers) || count($headers) !== count(array_unique($headers))) {
            fclose($handle);
            throw ValidationException::withMessages([
                'file' => 'CSV needs columns: name, category, stock, stock_unit, price. Optional columns: brand, reorder_threshold.',
            ]);
        }

        $rows = [];
        $errors = [];
        $line = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $line++;
            if (count($row) !== count($headers)) {
                $errors[] = "Row {$line} has a different number of columns than the header.";
                continue;
            }
            $item = array_combine($headers, $row);
            if (!filled($item['name'] ?? null)) {
                $errors[] = "Row {$line} is missing a product name.";
                continue;
            }

            $stock = str_replace([',', '₱', '$', ' '], '', trim((string) $item['stock']));
            $price = str_replace([',', '₱', '$', ' '], '', trim((string) $item['price']));
            $threshold = filled($item['reorder_threshold'] ?? null) ? trim((string) $item['reorder_threshold']) : '5';
            if (!is_numeric($stock) || (float) $stock < 0 || !is_numeric($price) || (float) $price < 0
                || !ctype_digit($threshold) || !filled($item['category'] ?? null) || !filled($item['stock_unit'] ?? null)) {
                $errors[] = "Row {$line} has an invalid category, stock unit, stock, price, or reorder threshold.";
                continue;
            }
            $rows[] = [$item, (float) $stock, (float) $price, (int) $threshold];
        }
        fclose($handle);
        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => implode(' ', $errors)]);
        }

        DB::transaction(function () use ($rows) {
            foreach ($rows as [$item, $stock, $price, $threshold]) {
            Product::create([
                'name' => trim($item['name']),
                'category' => trim($item['category']),
                'brand' => filled($item['brand'] ?? null) ? trim($item['brand']) : null,
                'stock' => $stock,
                'stock_unit' => trim($item['stock_unit']),
                'price' => $price,
                'reorder_threshold' => $threshold,
                'status' => $stock <= 0 ? 'Out of Stock' : ($stock <= $threshold ? 'Low Stock' : 'Available'),
            ]);
            }
        });

        return redirect()->route('product.management')->with('success', 'Imported '.count($rows).' products from CSV.');
    }

    public function destroy($id)
    {
        $product = DB::transaction(function () use ($id) {
            $product = Product::lockForUpdate()->findOrFail($id);
            if (OrderItem::onOpenOrders()->where('product_id', $product->id)->exists()) {
                throw ValidationException::withMessages(['delete' => 'This product is on an open order and cannot be deleted.']);
            }
            $product->delete();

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
