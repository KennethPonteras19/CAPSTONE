<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockIn;
use App\Models\Consumable;
use App\Models\InventoryLoss;
use App\Models\ProductWarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        $filters = $request->validate(['search' => 'nullable|string|max:255']);
        $products = Product::matchingSearch($filters['search'] ?? null)
            ->latest()
            ->paginate(15, ['*'], 'inventory_products_page')
            ->withQueryString();


        /*
        |--------------------------------------------------------------------------
        | PURCHASE ORDERS THAT CAN BE RECEIVED
        |--------------------------------------------------------------------------
        */

        $receiveSuppliers = PurchaseOrder::with(['items' => fn ($items) => $items
            ->whereColumn('received_quantity', '<', 'quantity')
            ->whereHas('product')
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

        $consumables = Consumable::latest()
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
            ? ProductWarehouseStock::with('product')->where('quantity', '>', 0)->get()
            : collect();

        return view(
            'admin.inventory-management',
            compact(
                'products',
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
        $validated = $request->validate([

            'product_id' => [
                'required',
                'exists:products,id'
            ],

            'quantity' => [
                'required',
                'integer',
                'min:1'
            ],

            'destination' => ['nullable', 'in:store,warehouse'],
            'store_price' => ['exclude_if:destination,warehouse', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],

            'purchase_order_id' => [
                'required',
                'exists:purchase_orders,id'
            ],
            'purchase_order_item_id' => ['nullable', 'integer'],

        ]);


        DB::transaction(function () use ($validated) {

            /*
            |--------------------------------------------------------------------------
            | GET PRODUCT
            |--------------------------------------------------------------------------
            */

            $product = Product::lockForUpdate()
                ->findOrFail(
                    $validated['product_id']
                );


            /*
            |--------------------------------------------------------------------------
            | GET PURCHASE ORDER
            |--------------------------------------------------------------------------
            */

            $purchaseOrder = PurchaseOrder::with('items')
                ->lockForUpdate()
                ->findOrFail(
                    $validated['purchase_order_id']
                );

            abort_unless(in_array($purchaseOrder->status, ['Ordered', 'Partially Received'], true), 422, 'This purchase order is no longer open for receiving.');

            /*
            |--------------------------------------------------------------------------
            | FIND PRODUCT INSIDE PO
            |--------------------------------------------------------------------------
            */

            $item = $purchaseOrder
                ->items()
                ->where(
                    'product_id',
                    $product->id
                )
                ->when(isset($validated['purchase_order_item_id']), fn ($items) => $items->whereKey($validated['purchase_order_item_id']))
                ->lockForUpdate()
                ->first();


            if (!$item) {

                abort(
                    422,
                    'This product is not included in the selected Purchase Order.'
                );
            }


            /*
            |--------------------------------------------------------------------------
            | REMAINING QUANTITY
            |--------------------------------------------------------------------------
            */

            $remaining =
                $item->quantity
                - $item->received_quantity;


            if ($validated['quantity'] > $remaining) {

                abort(
                    422,
                    'Received quantity cannot be greater than the remaining quantity in the Purchase Order.'
                );
            }


            /*
            |--------------------------------------------------------------------------
            | UPDATE RECEIVED QUANTITY
            |--------------------------------------------------------------------------
            */

            $item->received_quantity +=
                $validated['quantity'];

            $item->save();


            /*
            |--------------------------------------------------------------------------
            | UPDATE PRODUCT STOCK
            |--------------------------------------------------------------------------
            */

            if (($validated['destination'] ?? 'store') === 'warehouse') {
                abort_unless(Schema::hasTable('product_warehouse_stocks'), 503, 'Apply the inventory migrations before receiving stock into a warehouse.');
                $warehouse = ProductWarehouseStock::firstOrCreate(
                    ['product_id' => $product->id],
                    ['quantity' => 0]
                );
                $warehouse->increment('quantity', $validated['quantity']);
            } else {
                $product->stock += $validated['quantity'];

                if (isset($validated['store_price'])) {
                    $product->price = $validated['store_price'];
                    $product->price_pending = false;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | UPDATE PRODUCT STATUS
            |--------------------------------------------------------------------------
            */

            if ($product->stock <= $product->reorder_threshold) {

                $product->status = 'Low Stock';

            } else {

                $product->status = 'Available';
            }


            if (($validated['destination'] ?? 'store') !== 'warehouse') {
                $product->save();
            }


            /*
            |--------------------------------------------------------------------------
            | CHECK PURCHASE ORDER STATUS
            |--------------------------------------------------------------------------
            */

            $allReceived = $purchaseOrder
                ->items()
                ->whereColumn(
                    'received_quantity',
                    '<',
                    'quantity'
                )
                ->doesntExist();


            $anyReceived = $purchaseOrder
                ->items()
                ->where(
                    'received_quantity',
                    '>',
                    0
                )
                ->exists();


            if ($allReceived) {

                $purchaseOrder->status = 'Received';

            } elseif ($anyReceived) {

                $purchaseOrder->status =
                    'Partially Received';

            } else {

                $purchaseOrder->status = 'Ordered';
            }


            $purchaseOrder->save();


            /*
            |--------------------------------------------------------------------------
            | STOCK-IN HISTORY
            |--------------------------------------------------------------------------
            */

            StockIn::create([

                'product_id' =>
                    $product->id,

                'quantity' =>
                    $validated['quantity'],

                'supplier' =>
                    $purchaseOrder->supplier,

                'po_number' =>
                    $purchaseOrder->po_number,

                'received_at' =>
                    now(),

            ]);
        });


        return back()->with(
            'success',
            'Stock received successfully. Purchase Order updated.'
        );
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
