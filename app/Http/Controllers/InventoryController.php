<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockIn;
use App\Models\Consumable;
use App\Models\InventoryLoss;
use App\Models\OrderItem;
use App\Models\ProductWarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | INVENTORY PAGE
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | PRODUCTS
        |--------------------------------------------------------------------------
        */

        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'product_id' => 'nullable|integer|min:1',
        ]);
        [$products, $productGroups] = $this->groupedProducts($filters);
        $archivedProducts = Product::onlyTrashed()->latest('archived_at')->orderByDesc('id')
            ->paginate(15, ['*'], 'archived_products_page')->withQueryString()->fragment('inventory-archive');


        /*
        |--------------------------------------------------------------------------
        | PURCHASE ORDERS THAT CAN BE RECEIVED
        |--------------------------------------------------------------------------
        */

        $receiveSuppliers = PurchaseOrder::with(['items' => fn ($items) => $items
            ->whereColumn('received_quantity', '<', 'quantity')
            ->whereHas('product', fn ($products) => $products->withoutTrashed())
            ->with('product')])
            ->whereIn('status', [
                'Ordered',
                'Partially Received'
            ])
            ->latest('order_date')
            ->get()
            ->filter(fn (PurchaseOrder $order) => $order->items->isNotEmpty())
            ->groupBy('supplier')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);


        /*
        |--------------------------------------------------------------------------
        | STOCK-IN HISTORY
        |--------------------------------------------------------------------------
        */

        $stockIns = StockIn::with('product')
            ->latest('received_at')
            ->paginate(15, ['*'], 'stock_ins_page')
            ->withQueryString();


        /*
        |--------------------------------------------------------------------------
        | CONSUMABLES
        |--------------------------------------------------------------------------
        */

        $consumables = Consumable::with('sellingUnits')->latest()
            ->get();

        $lossProducts = Product::whereColumn('stock', '>', 'reserved_stock')
            ->orderBy('name')->get(['id', 'name', 'brand', 'stock', 'stock_unit', 'reserved_stock']);
        $lossConsumables = $consumables->filter(fn (Consumable $item) => $item->stock > $item->reserved_stock)->sortBy('name');


        /*
        |--------------------------------------------------------------------------
        | RETURN INVENTORY VIEW
        |--------------------------------------------------------------------------
        */

        $warehouseAvailable = Schema::hasTable('product_warehouse_stocks');
        $warehouseStocks = $warehouseAvailable
            ? ProductWarehouseStock::with('product')->whereHas('product')->where('quantity', '>', 0)->get()
                ->filter(fn (ProductWarehouseStock $stock) => $stock->product !== null)
            : collect();

        return view(
            'admin.inventory-management',
            compact(
                'products',
                'productGroups',
                'archivedProducts',
                'receiveSuppliers',
                'stockIns',
                'consumables',
                'warehouseStocks',
                'warehouseAvailable',
                'lossProducts',
                'lossConsumables'
            )
        );
    }

    private function groupedProducts(array $filters): array
    {
        $groups = Product::matchingSearch($filters['search'] ?? null)
            ->when(isset($filters['product_id']), fn ($query) => $query->whereKey($filters['product_id']))
            ->latest()->orderByDesc('id')
            ->get(['id', 'name', 'category', 'brand', 'stock_unit', 'units_per_box'])
            ->groupBy(fn (Product $product) => json_encode([
                Str::lower(Str::squish($product->name)),
                Str::lower(Str::squish($product->category ?? '')),
                Str::lower(Str::squish($product->brand ?? '')),
                Str::lower(Str::squish($product->stock_unit ?? '')),
                (int) $product->units_per_box,
            ], JSON_THROW_ON_ERROR))->values();

        $pageName = 'inventory_products_page';
        $page = LengthAwarePaginator::resolveCurrentPage($pageName);
        $pageGroups = $groups->forPage($page, 15);
        $records = Product::findMany($pageGroups->collapse()->pluck('id'))->keyBy('id');
        $productGroups = $pageGroups->map(fn ($group) => $group
            ->map(fn (Product $product) => $records->get($product->id))->filter()->values())
            ->filter(fn ($group) => $group->isNotEmpty())->keyBy(fn ($group) => $group->first()->id);

        $products = new LengthAwarePaginator($productGroups->map->first()->values(), $groups->count(), 15, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => $pageName,
        ]);

        return [$products->withQueryString(), $productGroups];
    }

    public function archiveProduct(int $id)
    {
        DB::transaction(function () use ($id) {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($id);
            if ($product->trashed()) {
                return;
            }

            $hasOpenOrder = OrderItem::onOpenOrders()->where('product_id', $id)->exists();
            $hasOpenPurchaseOrder = PurchaseOrderItem::where('product_id', $id)
                ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', ['Pending', 'Ordered', 'Partially Received']))
                ->exists();
            if ($product->reserved_stock > 0 || $hasOpenOrder || $hasOpenPurchaseOrder) {
                throw ValidationException::withMessages(['archive' => 'Finish or cancel the open orders for this product before archiving it.']);
            }

            $product->delete();
        }, 3);

        return redirect()->route('inventory.management')->with('success', 'Product archived.');
    }

    public function restoreProduct(int $id)
    {
        DB::transaction(function () use ($id) {
            $product = Product::withTrashed()->lockForUpdate()->findOrFail($id);
            if ($product->trashed()) {
                $product->restore();
            }
        }, 3);

        return redirect()->route('inventory.management')->with('success', 'Product restored to inventory.');
    }

    public function recordLoss(Request $request)
    {
        $data = $request->validateWithBag('inventoryLoss', [
            'loss_key' => ['required', 'uuid'],
            'item' => ['required', 'string', 'max:31', 'regex:/\A(?:product|consumable):[1-9][0-9]*\z/'],
            'loss_quantity' => ['required', 'numeric', 'decimal:0,3', 'min:0.001'],
            'cause' => ['required', 'string', 'max:500'],
        ]);
        [$type, $id] = explode(':', $data['item'], 2);
        $model = $type === 'product' ? Product::class : Consumable::class;
        $quantity = (float) $data['loss_quantity'];
        $admin = $request->user('admin');

        DB::transaction(function () use ($data, $type, $id, $model, $quantity, $admin) {
            $item = $model::lockForUpdate()->find($id);

            if (InventoryLoss::where('request_key', $data['loss_key'])->exists()) {
                return;
            }

            if (! $item) {
                throw ValidationException::withMessages(['item' => 'Select an item that is still in inventory.'])->errorBag('inventoryLoss');
            }

            $unit = $item instanceof Product ? $item->stock_unit : $item->unit;
            $available = max(0, round($item->availableStock() - (float) $item->reserved_stock, 3));
            if ($item instanceof Product && floor($quantity) !== $quantity) {
                throw ValidationException::withMessages(['loss_quantity' => 'Enter a whole number for this product.'])->errorBag('inventoryLoss');
            }
            if ($quantity > $available) {
                throw ValidationException::withMessages([
                    'loss_quantity' => "Only {$available} {$unit} can be deducted from unreserved store stock.",
                ])->errorBag('inventoryLoss');
            }

            $loss = InventoryLoss::createOrFirst(['request_key' => $data['loss_key']], [
                'item_type' => $type,
                'item_id' => $item->id,
                'item_name' => $item->name,
                'unit' => $unit,
                'quantity' => $quantity,
                'cause' => $data['cause'],
                'admin_id' => $admin->id,
                'recorded_by' => $admin->name,
            ]);
            if ($loss->wasRecentlyCreated) {
                $item->stock = round($item->stock - $quantity, 3);
                if ($item instanceof Product) {
                    $item->status = $item->stock <= 0 ? 'Out of Stock' : ($item->stock <= $item->reorder_threshold ? 'Low Stock' : 'Available');
                }
                $item->save();
            }
        }, 3);

        return back()->with('success', 'Stock loss recorded.');
    }


    /*
    |--------------------------------------------------------------------------
    | RECEIVE STOCK
    |--------------------------------------------------------------------------
    */

    public function receiveStock(Request $request)
    {
        $batch = $request->has('items');
        $prefix = $batch ? 'items.*.' : '';
        $rules = [
            'destination' => ['nullable', 'in:store,warehouse'],
            $prefix.'product_id' => ['required', 'integer', 'exists:products,id'],
            $prefix.'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'],
            $prefix.'quantity' => ['required', 'integer', 'min:1'],
            $prefix.'store_price' => ['exclude_if:destination,warehouse', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
        ];
        if ($batch) {
            $rules['items'] = ['required', 'array', 'min:1'];
            $rules['selection_count'] = ['nullable', 'integer', 'min:1'];
            $rules['items.*.purchase_order_item_id'] = ['required', 'integer', 'distinct'];
            $rules['items.*.expected_received'] = ['required', 'integer', 'min:0'];
        } else {
            $rules['purchase_order_item_id'] = ['nullable', 'integer'];
        }

        $validated = $request->validateWithBag('receiveStock', $rules);
        $lines = collect($batch ? $validated['items'] : [$validated]);
        if (isset($validated['selection_count']) && (int) $validated['selection_count'] !== $lines->count()) {
            $this->invalidReceipt('Some selected purchase order lines were missing from the request. Review the selection and try again.');
        }
        $warehouse = ($validated['destination'] ?? 'store') === 'warehouse';
        abort_if($warehouse && ! Schema::hasTable('product_warehouse_stocks'), 503,
            'Apply the inventory migrations before receiving stock into a warehouse.');

        DB::transaction(function () use ($lines, $warehouse) {
            // Keep the same lock order across batches and single-line receipts.
            $products = Product::whereKey($lines->pluck('product_id')->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $orders = PurchaseOrder::whereKey($lines->pluck('purchase_order_id')->all())
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($orders->pluck('supplier')->uniqueStrict()->count() > 1) {
                $this->invalidReceipt('Select purchase order lines from the same supplier.');
            }

            $prices = [];
            foreach ($lines as $line) {
                $product = $products->get($line['product_id']);
                $order = $orders->get($line['purchase_order_id']);
                if (! $product || ! $order || ! in_array($order->status, ['Ordered', 'Partially Received'], true)) {
                    $this->invalidReceipt('A selected purchase order or product is no longer open for receiving.');
                }

                $item = $order->items()->where('product_id', $product->id)
                    ->when(isset($line['purchase_order_item_id']), fn ($items) => $items->whereKey($line['purchase_order_item_id']))
                    ->orderBy('id')->lockForUpdate()->first();
                if (! $item) {
                    $this->invalidReceipt('A selected product is not part of its purchase order.');
                }
                if (isset($line['expected_received']) && (int) $line['expected_received'] !== (int) $item->received_quantity) {
                    $this->invalidReceipt("The received quantity for {$product->name} on {$order->po_number} changed. Review the remaining quantity and try again.");
                }
                $quantity = (int) $line['quantity'];
                if ($quantity > $item->quantity - $item->received_quantity) {
                    $this->invalidReceipt("The quantity for {$product->name} exceeds the remaining stock on {$order->po_number}.");
                }

                $item->increment('received_quantity', $quantity);
                if ($warehouse) {
                    ProductWarehouseStock::firstOrCreate(['product_id' => $product->id], ['quantity' => 0])
                        ->increment('quantity', $quantity);
                } else {
                    $product->stock += $quantity;
                    if (isset($line['store_price'])) {
                        $price = (int) round($line['store_price'] * 100);
                        if (isset($prices[$product->id]) && $prices[$product->id] !== $price) {
                            $this->invalidReceipt("Use the same new store price for each selected line of {$product->name}.");
                        }
                        $prices[$product->id] = $price;
                        $product->price = $line['store_price'];
                        $product->price_pending = false;
                    }
                    $product->status = $product->stock <= $product->reorder_threshold ? 'Low Stock' : 'Available';
                    $product->save();
                }

                StockIn::create([
                    'product_id' => $product->id, 'quantity' => $quantity, 'supplier' => $order->supplier,
                    'po_number' => $order->po_number, 'received_at' => now(),
                ]);
            }

            foreach ($orders as $order) {
                $hasRemaining = $order->items()->whereColumn('received_quantity', '<', 'quantity')->exists();
                $order->update(['status' => $hasRemaining ? 'Partially Received' : 'Received']);
            }
        }, 3);

        return back()->with('success', 'Stock received successfully. Purchase orders updated.');
    }

    private function invalidReceipt(string $message): never
    {
        throw ValidationException::withMessages(['items' => $message])->errorBag('receiveStock');
    }

    public function transferToStore(Request $request)
    {
        abort_unless(Schema::hasTable('product_warehouse_stocks'), 503, 'Apply the inventory migrations before transferring warehouse stock.');

        $data = $request->validate([
            'product_id' => ['required', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($data) {
            $warehouse = ProductWarehouseStock::where('product_id', $data['product_id'])
                ->lockForUpdate()->first();
            abort_unless($warehouse && $warehouse->quantity >= $data['quantity'], 422, 'Warehouse stock is lower than the requested transfer.');
            $product = Product::whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            $warehouse->decrement('quantity', $data['quantity']);
            $product->stock += $data['quantity'];
            $product->status = $product->stock <= 0 ? 'Out of Stock' : ($product->stock <= $product->reorder_threshold ? 'Low Stock' : 'Available');
            $product->save();
        });

        return back()->with('success', 'Stock transferred from warehouse to store.');
    }


    /*
    |--------------------------------------------------------------------------
    | ADD CONSUMABLE
    |--------------------------------------------------------------------------
    */

    public function storeConsumable(Request $request)
    {
        $validated = $request->validate([

            'name' => [
                'required',
                'string',
                'max:255'
            ],

            'unit' => [
                'required',
                'string',
                'max:50'
            ],

            'quantity' => [
                'required',
                'numeric',
                'min:0'
            ],

        ]);


        Consumable::create([

            'name' =>
                $validated['name'],

            'unit' =>
                $validated['unit'],

            'quantity' =>
                $validated['quantity'],

        ]);


        return back()->with(
            'success',
            'Consumable added successfully.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE CONSUMABLE
    |--------------------------------------------------------------------------
    */

    public function updateConsumable(
        Request $request,
        $id
    ) {

        $validated = $request->validate([

            'name' => [
                'required',
                'string',
                'max:255'
            ],

            'unit' => [
                'required',
                'string',
                'max:50'
            ],

            'quantity' => [
                'required',
                'numeric',
                'min:0'
            ],

        ]);


        $consumable =
            Consumable::findOrFail($id);


        $consumable->update([

            'name' =>
                $validated['name'],

            'unit' =>
                $validated['unit'],

            'quantity' =>
                $validated['quantity'],

        ]);


        return back()->with(
            'success',
            'Consumable updated successfully.'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE CONSUMABLE
    |--------------------------------------------------------------------------
    */

    public function deleteConsumable($id)
    {
        $consumable =
            Consumable::findOrFail($id);


        $consumable->delete();


        return back()->with(
            'success',
            'Consumable deleted successfully.'
        );
    }
}
