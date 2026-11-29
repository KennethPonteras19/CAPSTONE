<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Management | TMTA POS</title>

    <link rel="stylesheet" href="{{ asset('css/sales.css') }}?v={{ filemtime(public_path('css/sales.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/inventory.css') }}?v={{ filemtime(public_path('css/inventory.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/table-pagination.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    @include('admin.partials.assets')

    <style>
        .consumable-section-header {
            display:flex; justify-content:space-between; align-items:center;
            margin:35px 0 15px; gap:15px;
        }
        .consumable-section-header h2 { margin:0; }
        .add-consumable-btn, .consumable-save-btn {
            background:#218838; color:white; border:0; padding:11px 16px;
            border-radius:7px; cursor:pointer;
        }
        .add-consumable-btn:hover, .consumable-save-btn:hover { background:#1b7030; }
        .consumable-table-container {
            background:white; border-radius:10px; overflow-x:auto; margin-bottom:30px;
        }
        .consumable-table { width:100%; border-collapse:collapse; }
        .consumable-table th { background:#f5f5f5; padding:14px; text-align:left; }
        .consumable-table td { padding:14px; border-top:1px solid #eee; }
        .consumable-status-active, .consumable-status-inactive {
            padding:5px 10px; border-radius:20px; font-size:12px;
        }
        .consumable-status-active { background:#d4edda; color:#155724; }
        .consumable-status-inactive { background:#f8d7da; color:#721c24; }
        .consumable-stock-ok { color:#218838; font-weight:bold; }
        .consumable-stock-low { color:#e67e22; font-weight:bold; }
        .consumable-stock-out { color:#dc3545; font-weight:bold; }

        .consumable-form-modal {
            display:none; position:fixed; inset:0; background:rgba(0,0,0,.55);
            justify-content:center; align-items:center; z-index:11000;
            padding:15px; box-sizing:border-box;
        }
        .consumable-form-content {
            background:white; width:600px; max-width:95%; max-height:90vh; overflow-y:auto;
            padding:25px; border-radius:12px; box-sizing:border-box;
        }
        .consumable-toolbar { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .consumable-search {
            min-height:42px; padding:10px 12px;
            border:1px solid #ccc; border-radius:7px;
        }
        .add-consumable-btn { white-space:nowrap; }
        .consumable-actions { display:flex; gap:5px; flex-wrap:wrap; }
        .consumable-actions button {
            border:0; color:white; padding:6px 9px; border-radius:5px;
            cursor:pointer; font-size:12px;
        }
        .consumable-edit-btn { background:#007bff; }
        .consumable-toggle-btn { background:#f39c12; }
        .consumable-delete-btn { background:#dc3545; }
        .consumable-form-content h3 { margin-top:0; margin-bottom:20px; }
        .consumable-form-group { margin-bottom:15px; }
        .consumable-form-group label { display:block; margin-bottom:6px; font-weight:bold; }
        .consumable-form-group input, .consumable-form-group select {
            width:100%; box-sizing:border-box; padding:11px;
            border:1px solid #ccc; border-radius:7px; font-size:14px;
        }
        .consumable-form-group input:focus, .consumable-form-group select:focus {
            outline:none; border-color:#007bff;
        }
        .consumable-form-row {
            display:grid; grid-template-columns:1fr 1fr; gap:15px;
        }
        .consumable-form-actions {
            display:flex; justify-content:flex-end; gap:10px; margin-top:20px;
        }
        .consumable-cancel-btn {
            background:#777; color:white; border:0; padding:10px 18px;
            border-radius:7px; cursor:pointer;
        }
        .receive-help-text { display:block; margin-top:7px; color:#666; font-size:12px; }
        .inventory-product-actions { display:flex; align-items:center; flex-wrap:wrap; gap:6px; }
        .inventory-archive-btn {
            min-height:34px; padding:8px 10px; border:1px solid var(--ui-border);
            border-radius:6px; background:transparent; color:var(--ink); cursor:pointer; white-space:nowrap;
        }
        .inventory-archive-btn:hover { border-color:currentColor; }
        .inventory-archive-btn i { margin-inline-end:4px; }
        .inventory-group summary { cursor:pointer; font-weight:600; }
        .inventory-group-record { padding:8px 0; border-bottom:1px solid var(--ui-border); }
        .inventory-group-record p { margin:0 0 6px; }
        .inventory-product-link { color:#075ea8; text-decoration:underline; text-underline-offset:3px; }
        html[data-theme="dark"] .inventory-product-link { color:#8bc6ff; }
        .inventory-archive { margin-top:30px; }

        /* Warehouse Stock follows the same responsive content area as the other sections. */
        .warehouse-stock-section {
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
            min-width: 0;
            margin: 30px 0 0;
        }

        .warehouse-stock-section .table-container {
            width: 100%;
            max-width: 100%;
            overflow-x: auto;
        }

        .warehouse-stock-section table {
            width: 100%;
            min-width: 650px;
        }

        .warehouse-stock-section form {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        #receiveProductId:disabled, #receiveQuantity:disabled {
            background:#f2f2f2; cursor:not-allowed;
        }
        .alert-success, .alert-error {
            padding:12px 16px; margin:15px 0; border-radius:7px;
        }
        .alert-success { background:#d4edda; color:#155724; }
        .alert-error { background:#f8d7da; color:#721c24; }
        @media(max-width:700px) {
            .consumable-form-row { grid-template-columns:1fr; }
            .consumable-section-header {
                flex-direction:column; align-items:stretch;
            }
        }
    </style>
</head>

<body class="admin-workspace dashboard-theme">
@include('partials.workspace.sidebar')

<div class="main admin-page">
    <x-admin-page-header title="Inventory Management" subtitle="Track stock, consumables, and warehouse transfers.">
        <button type="button" class="admin-page-action" onclick="openReceiveModal()">
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Receive Stock
        </button>
    </x-admin-page-header>

    <form class="admin-page-search" method="GET" action="{{ route('inventory.management') }}" role="search">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search products" aria-label="Search products"
               autocomplete="off" maxlength="255" data-product-suggestions="{{ route('inventory.product-suggestions') }}" data-submit-suggestion>
    </form>

    @if(session('success'))
        <div class="alert-success">
            <i class="fa-solid fa-circle-check"></i> {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert-error">
            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @moduleRoute('admin', 'inventory.losses.store')
        @include('admin.partials.inventory-loss-form')
    @endmoduleRoute

    <!-- REGULAR PRODUCTS -->
    <div class="table-container" id="inventory-products">
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>Last Updated</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($products as $product)
                    @php
                        $group = $productGroups[$product->id];
                        $grouped = $group->count() > 1;
                        $stock = $group->sum('stock');
                        $statuses = $group->map(fn ($item) => match (true) {
                            $item->isPricePending() => 'Price pending',
                            $item->stock <= 0 => 'Out of Stock',
                            $item->stock <= ($item->reorder_threshold ?? 5) => 'Low Stock',
                            default => 'In Stock',
                        });
                        $status = $statuses->unique()->count() > 1 ? 'Mixed' : $statuses->first();
                        $class = $status === 'In Stock' ? 'status-ok' : 'status-low';
                    @endphp
                    <tr>
                        <td>
                            @moduleRoute('admin', 'product.management')
                                <a class="inventory-product-link" href="{{ route('product.management', ['product_id' => $product->id]).'#productTable' }}">{{ $product->name }}</a>
                            @else
                                {{ $product->name }}
                            @endmoduleRoute
                            @if($product->brand)<small>{{ $product->brand }}</small>@endif
                        </td>
                        <td>{{ $product->category ?? 'N/A' }}</td>
                        <td><strong>{{ (!$grouped ? $product->boxStockLabel() : null) ?? trim($stock.' '.$product->stock_unit) }}</strong></td>
                        <td class="{{ $class }}">{{ $status }}</td>
                        <td>{{ $group->max('updated_at')?->format('M d, Y h:i A') ?? 'N/A' }}</td>
                        <td>
                            @if($grouped)
                                <details class="inventory-group">
                                    <summary>View {{ $group->count() }} records</summary>
                                    @foreach($group as $record)
                                        <div class="inventory-group-record">
                                            <p>
                                                @moduleRoute('admin', 'product.management')
                                                    <a class="inventory-product-link" href="{{ route('product.management', ['product_id' => $record->id]).'#productTable' }}"
                                                       aria-label="View {{ $record->name }} record {{ $record->id }} in Product Management">#{{ $record->id }}</a>
                                                @else
                                                    #{{ $record->id }}
                                                @endmoduleRoute
                                                · {{ $record->boxStockLabel() ?? trim($record->stock.' '.$record->stock_unit) }} · {{ $statuses[$loop->index] }}
                                            </p>
                                            @include('admin.partials.inventory-product-actions', ['product' => $record])
                                        </div>
                                    @endforeach
                                </details>
                            @else
                                @include('admin.partials.inventory-product-actions')
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;">No products found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.table-pagination', ['paginator' => $products])
    @if(request()->filled('product_id'))
        <a class="ui-back" href="{{ route('inventory.management').'#inventory-products' }}">Show all products</a>
    @endif

    <!-- CONSUMABLES SUMMARY -->
    <div class="consumable-section-header">
        <h2><i class="fa-solid fa-cubes" aria-hidden="true"></i> Consumables</h2>
        @if($consumables->isNotEmpty())
            <div class="consumable-toolbar">
                @if($consumables->count() > 1)
                    <input type="search" class="consumable-search" placeholder="Search consumables" aria-label="Search consumables"
                           aria-controls="consumableTable" oninput="filterConsumables(this.value)">
                @endif
                @moduleRoute('admin', 'consumables.store')
                    <button type="button" class="add-consumable-btn" onclick="openAddConsumableForm()">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Consumable
                    </button>
                @endmoduleRoute
            </div>
        @endif
    </div>

    <div class="consumable-table-container">
        <table class="consumable-table" id="consumableTable">
            <thead>
                <tr>
                    <th>Consumable</th><th>Category</th><th>Stock</th>
                    <th>Unit</th><th>Status</th><th>Last Updated</th>
                    @if($consumables->isNotEmpty())<th>Actions</th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse($consumables as $consumable)
                    @php
                        if ($consumable->stock <= 0) {
                            $consumableStatus = 'Out of Stock';
                            $consumableClass = 'consumable-stock-out';
                        } elseif ($consumable->stock <= $consumable->minimum_stock) {
                            $consumableStatus = 'Low Stock';
                            $consumableClass = 'consumable-stock-low';
                        } else {
                            $consumableStatus = 'In Stock';
                            $consumableClass = 'consumable-stock-ok';
                        }
                    @endphp
                    <tr>
                        <td><strong>{{ $consumable->name }}</strong></td>
                        <td>{{ $consumable->category ?: '-' }}</td>
                        <td><strong class="{{ $consumableClass }}">{{ number_format((float)$consumable->stock, 3) }}</strong></td>
                        <td>{{ $consumable->unit }}</td>
                        <td>
                            @if($consumable->is_active)
                                <span class="consumable-status-active">Active</span>
                            @else
                                <span class="consumable-status-inactive">Inactive</span>
                            @endif
                        </td>
                        <td>{{ $consumable->updated_at ? $consumable->updated_at->format('M d, Y h:i A') : 'N/A' }}</td>
                        <td>
                            <div class="consumable-actions">
                                @moduleRoute('admin', 'consumables.update')
                                    <button type="button" class="consumable-edit-btn" title="Edit" aria-label="Edit {{ $consumable->name }}"
                                            onclick='openEditConsumableForm(@json($consumable))'>
                                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                    </button>
                                @endmoduleRoute
                                @moduleRoute('admin', 'consumables.toggle-status')
                                    <form action="{{ route('consumables.toggle-status', $consumable->id) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="consumable-toggle-btn" title="{{ $consumable->is_active ? 'Deactivate' : 'Activate' }}"
                                                aria-label="{{ $consumable->is_active ? 'Deactivate' : 'Activate' }} {{ $consumable->name }}"
                                                onclick="return confirm('{{ $consumable->is_active ? 'Deactivate this consumable?' : 'Activate this consumable?' }}')">
                                            <i class="fa-solid {{ $consumable->is_active ? 'fa-ban' : 'fa-check' }}" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @endmoduleRoute
                                @moduleRoute('admin', 'consumables.delete')
                                    <form action="{{ route('consumables.delete', $consumable->id) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="consumable-delete-btn" title="Delete" aria-label="Delete {{ $consumable->name }}"
                                                onclick="return confirm('Permanently delete this consumable?')">
                                            <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @endmoduleRoute
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:30px;">
                            No consumables added yet.
                            @moduleRoute('admin', 'consumables.store')
                                <br>
                                <button type="button" class="add-consumable-btn" style="margin-top:10px;" onclick="openAddConsumableForm()">
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Consumable
                                </button>
                            @endmoduleRoute
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- STOCK-IN HISTORY -->
    <h2 class="history-title"><i class="fa-solid fa-clock-rotate-left"></i> Stock-In History</h2>
    <div class="table-container">
        <table>
            <thead>
                <tr><th>Date</th><th>Product</th><th>Quantity</th><th>Supplier</th><th>PO No.</th></tr>
            </thead>
            <tbody>
                @forelse($stockIns as $stockIn)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($stockIn->received_at)->format('M d, Y h:i A') }}</td>
                        <td>{{ $stockIn->product->name ?? 'N/A' }}</td>
                        <td class="quantity-plus">+{{ $stockIn->quantity }}</td>
                        <td>{{ $stockIn->supplier ?? 'N/A' }}</td>
                        <td>{{ $stockIn->po_number ?? 'N/A' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="text-align:center;">No stock-in history yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.table-pagination', ['paginator' => $stockIns])

    <section class="inventory-history-section warehouse-stock-section" style="margin-top:30px">
        <h2>Warehouse stock</h2>
        @unless($warehouseAvailable)
            <p class="receive-help-text">Apply the pending database migrations to enable warehouse balances and transfers.</p>
        @endunless
        <div class="table-container"><table>
            <thead><tr><th>Product</th><th>Warehouse quantity</th><th>Transfer to store</th></tr></thead>
            <tbody>
            @forelse($warehouseStocks as $warehouseStock)
                <tr><td>{{ $warehouseStock->product->name }}</td><td>{{ $warehouseStock->product->boxStockLabel($warehouseStock->quantity) ?? trim($warehouseStock->quantity.' '.$warehouseStock->product->stock_unit) }}</td>
                    <td><form method="POST" action="{{ route('inventory.warehouse.transfer') }}">@csrf
                        <input type="hidden" name="product_id" value="{{ $warehouseStock->product_id }}">
                        <input type="number" name="quantity" min="1" max="{{ $warehouseStock->quantity }}" required aria-label="Transfer quantity for {{ $warehouseStock->product->name }}">
                        <button type="submit">Transfer to store</button>
                    </form></td></tr>
            @empty
                <tr><td colspan="3">No warehouse stock recorded yet. Receive a purchase order into the warehouse to begin.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>

    <section class="inventory-history-section inventory-archive" id="inventory-archive" aria-labelledby="inventory-archive-title">
        <h2 id="inventory-archive-title">Archived Products</h2>
        <div class="table-container">
            <table>
                <thead>
                    <tr><th>Product</th><th>Category</th><th>Brand</th><th>Store stock</th><th>Archived</th><th>Action</th></tr>
                </thead>
                <tbody>
                    @forelse($archivedProducts as $product)
                        <tr>
                            <td>
                                @moduleRoute('admin', 'product.management')
                                    <a class="inventory-product-link" href="{{ route('product.management', ['product_id' => $product->id]).'#productTable' }}">{{ $product->name }}</a>
                                @else
                                    {{ $product->name }}
                                @endmoduleRoute
                            </td>
                            <td>{{ $product->category ?: 'N/A' }}</td>
                            <td>{{ $product->brand ?: 'N/A' }}</td>
                            <td>{{ $product->boxStockLabel() ?? trim($product->stock.' '.$product->stock_unit) }}</td>
                            <td>{{ $product->archived_at->format('M d, Y h:i A') }}</td>
                            <td>
                                @moduleRoute('admin', 'inventory.products.restore')
                                    <form method="POST" action="{{ route('inventory.products.restore', $product->id) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="inventory-archive-btn" aria-label="Restore {{ $product->name }}">
                                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Restore
                                        </button>
                                    </form>
                                @endmoduleRoute
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="text-align:center;">No archived products.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @include('partials.table-pagination', ['paginator' => $archivedProducts])
    </section>
</div>

<!-- RECEIVE STOCK MODAL -->
<div id="receiveModal" class="modal-overlay" style="display:none;">
    <div class="modal-box">
        <div class="modal-header">
            <h2><i class="fa-solid fa-box"></i> Receive Stock</h2>
            <button type="button" class="close-btn" onclick="closeReceiveModal()">&times;</button>
        </div>

        <form action="{{ route('inventory.updateStock') }}" method="POST" id="receiveStockForm">
            @csrf
            <div class="form-group">
                <label for="stockDestination">Receive into</label>
                <select name="destination" id="stockDestination">
                    <option value="store">Store</option>
                    <option value="warehouse">Warehouse</option>
                </select>
            </div>
            <div class="form-group">
                <label for="receivePurchaseOrderId">Purchase Order</label>
                <select name="purchase_order_id" id="receivePurchaseOrderId" required>
                    <option value="">Select Purchase Order</option>
                    @foreach($purchaseOrders as $purchaseOrder)
                        <option value="{{ $purchaseOrder->id }}">
                            {{ $purchaseOrder->po_number }} - {{ $purchaseOrder->supplier }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label for="receiveProductId">Product</label>
                <select name="product_id" id="receiveProductId" required disabled>
                    <option value="">Select Purchase Order First</option>
                </select>
                <small id="receiveProductInfo" class="receive-help-text">
                    Select a purchase order to view its products.
                </small>
            </div>

            <div class="form-group">
                <label for="receiveQuantity">Quantity Received</label>
                <input type="number" name="quantity" id="receiveQuantity"
                    min="1" step="1" required disabled placeholder="Select a product first">
                <small id="receiveQuantityInfo" class="receive-help-text"></small>
            </div>

            <div class="form-group" id="receiveStorePriceGroup">
                <label for="receiveStorePrice">Store Price (optional)</label>
                <input type="number" name="store_price" id="receiveStorePrice"
                    min="0.01" max="99999999.99" step="0.01" disabled
                    placeholder="Select a product first" aria-describedby="receiveStorePriceHelp">
                <small id="receiveStorePriceHelp" class="receive-help-text">
                    Enter a new selling price per stock unit to update Product Inventory.
                </small>
            </div>

            <div class="modal-actions">
                <button type="button" class="cancel-btn" onclick="closeReceiveModal()">Cancel</button>
                <button type="submit" class="submit-btn">
                    <i class="fa-solid fa-box"></i> Receive Stock
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ADD / EDIT CONSUMABLE FORM MODAL -->
<div id="consumableFormModal" class="consumable-form-modal">
    <div class="consumable-form-content">
        <h3 id="consumableFormTitle"><i class="fa-solid fa-plus"></i> Add Consumable</h3>

        <form id="consumableForm" action="{{ route('consumables.store') }}" method="POST">
            @csrf
            <div id="consumableMethodContainer"></div>

            <div class="consumable-form-group">
                <label for="consumable_name">Consumable Name</label>
                <input type="text" name="name" id="consumable_name" placeholder="Example: Sand" required>
            </div>
            <div class="consumable-form-group">
                <label for="consumable_category_select">Category</label>
                <input type="hidden" name="category" id="consumable_category">
                <select id="consumable_category_select" onchange="updateConsumableCategory()">
                    <option value="">Select Category</option>
                    <option value="Construction Materials">
                        Construction Materials
                    </option>
                    @foreach($consumables->pluck('category')->filter()->unique()->sort() as $category)
                        @if($category !== 'Construction Materials')
                            <option value="{{ $category }}">{{ $category }}</option>
                        @endif
                    @endforeach
                    <option value="__other__">Other (enter a category)</option>
                </select>
                <input type="text" id="consumable_custom_category" placeholder="Enter category" hidden oninput="updateConsumableCategory()">
            </div>

            <div class="consumable-form-row">
                <div class="consumable-form-group">
                    <label for="consumable_unit">Unit of Measure</label>
                    <select name="unit" id="consumable_unit" required>
                        <option value="pcs" data-price-unit="piece (pcs)">Pieces (pcs)</option>
                        <option value="kg">Kilograms (kg)</option>
                        <option value="g">Grams (g)</option>
                        <option value="m3">Cubic Meter (m³)</option>
                        <option value="ft3" data-unit-symbol="ft³" data-price-unit="cubic foot (ft³)">Cubic Feet (ft³)</option>
                        <option value="liter">Liters (L)</option>
                        <option value="meter">Meters (m)</option>
                        <option value="yard">Yards (yd)</option>
                        <option value="ft" data-unit-symbol="ft" data-price-unit="foot (ft)">Feet (ft)</option>
                        <option value="in">Inches (in)</option>
                        <option value="cm">Centimeters (cm)</option>
                        <option value="mm">Millimeters (mm)</option>
                        <option value="ton">Metric tons (t)</option>
                        <option value="lb">Pounds (lb)</option>
                        <option value="gal">Gallons (gal)</option>
                        <option value="bag">Bags</option>
                        <option value="box">Boxes</option>
                        <option value="pack">Packs</option>
                        <option value="roll">Rolls</option>
                        <option value="sheet">Sheets</option>
                        <option value="pair">Pairs</option>
                        <option value="set">Sets</option>
                    </select>
                </div>
                <div class="consumable-form-group">
                    <label for="consumable_stock" id="consumableStockLabel">Current Stock (pcs)</label>
                    <input type="number" name="stock" id="consumable_stock" min="0" step="0.001" value="0" required>
                </div>
            </div>

            <div class="consumable-form-row">
                <div class="consumable-form-group">
                    <label for="consumable_minimum_stock" id="consumableMinimumStockLabel">Minimum Stock (pcs)</label>
                    <input type="number" name="minimum_stock" id="consumable_minimum_stock" min="0" step="0.001" value="0" required>
                </div>
                <div class="consumable-form-group">
                    <label for="consumable_price" id="consumablePriceLabel">Price per pcs</label>
                    <input type="number" name="price" id="consumable_price" min="0" step="0.01" value="0" required>
                </div>
            </div>
            <div class="consumable-form-group">
                <label for="consumable_truck_load_quantity" id="consumableTruckLoadQuantityLabel">Units per Truck Load</label>
                <input type="number" name="truck_load_quantity" id="consumable_truck_load_quantity"
                    min="0.001" max="1000000" step="0.001" placeholder="Example: 100">
                <small id="consumableTruckLoadQuantityHelp">Required together with a truckload price. The quantity is in the selected unit.</small>
            </div>
            <div class="consumable-form-group">
                <label for="consumable_truck_load_price">Truck Load Price (optional)</label>
                <input type="number" name="truck_load_price" id="consumable_truck_load_price"
                    min="0" step="0.01" placeholder="Price for one truckload">
                <small>Customers can order by truckload when both truckload fields are set.</small>
            </div>
            <p id="consumableUnitHelp" role="status" aria-live="polite" style="margin:0 0 15px;color:#666;font-size:13px;">
                Stock and price are recorded per pcs.
            </p>

            <div class="consumable-form-actions">
                <button type="button" class="consumable-cancel-btn" onclick="closeConsumableForm()">Cancel</button>
                <button type="submit" class="consumable-save-btn">
                    <i class="fa-solid fa-save"></i> <span id="consumableSaveText">Add Consumable</span>
                </button>
            </div>
        </form>
    </div>
</div>

@php
    $receiveOrderData = $purchaseOrders->mapWithKeys(function ($purchaseOrder) {
        return [
            $purchaseOrder->id => $purchaseOrder->items->map(function ($item) {
                $ordered = (int) $item->quantity;
                $received = (int) ($item->received_quantity ?? 0);

                return [
                    'product_id' => (int) $item->product_id,
                    'name' => $item->product->name ?? 'Unknown Product',
                    'ordered' => $ordered,
                    'received' => $received,
                    'remaining' => max(0, $ordered - $received),
                    'stock' => (int) ($item->product->stock ?? 0),
                    'store_price' => $item->product?->isPricePending() ? null : $item->product?->price,
                    'unit' => $item->product->stock_unit ?? '',
                ];
            })->values()
        ];
    });
@endphp

@include('partials.product-search')
<script>
const purchaseOrderItems = {{ \Illuminate\Support\Js::from($receiveOrderData) }};
let preferredProductId = '';

function openReceiveModal(productId = '', productName = '') {
    const poSelect = document.getElementById('receivePurchaseOrderId');
    preferredProductId = productId ? String(productId) : '';
    document.getElementById('stockDestination').value = 'store';
    poSelect.value = '';
    resetReceiveProductOptions();
    document.getElementById('receiveModal').style.display = 'flex';
}

function resetReceiveProductOptions() {
    const productSelect = document.getElementById('receiveProductId');
    const quantityInput = document.getElementById('receiveQuantity');

    productSelect.innerHTML = '<option value="">Select Purchase Order First</option>';
    productSelect.disabled = true;
    syncReceiveStorePrice();

    quantityInput.value = '';
    quantityInput.max = '';
    quantityInput.disabled = true;
    quantityInput.setCustomValidity('');

    document.getElementById('receiveProductInfo').textContent =
        'Select a purchase order to view its products.';
    document.getElementById('receiveQuantityInfo').textContent = '';
}

function loadProductsForPurchaseOrder() {
    const poId = document.getElementById('receivePurchaseOrderId').value;
    const productSelect = document.getElementById('receiveProductId');
    const quantityInput = document.getElementById('receiveQuantity');
    const productInfo = document.getElementById('receiveProductInfo');
    const quantityInfo = document.getElementById('receiveQuantityInfo');

    productSelect.innerHTML = '<option value="">Select Product</option>';
    syncReceiveStorePrice();
    quantityInput.value = '';
    quantityInput.max = '';
    quantityInput.disabled = true;
    quantityInput.setCustomValidity('');
    quantityInfo.textContent = '';

    if (!poId) {
        resetReceiveProductOptions();
        return;
    }

    const items = purchaseOrderItems[poId] || [];
    const remainingItems = items.filter(item => Number(item.remaining) > 0);

    if (remainingItems.length === 0) {
        productSelect.innerHTML = '<option value="">No available products</option>';
        productSelect.disabled = true;
        productInfo.textContent = 'All products in this purchase order have been received.';
        return;
    }

    productSelect.disabled = false;

    remainingItems.forEach(item => {
        const option = document.createElement('option');
        option.value = String(item.product_id);
        option.textContent =
            String(item.name || '')
            .replace(/\s*[—|]\s*Remaining\s*:.*/i, '')
            .trim();

        option.dataset.remaining = String(item.remaining);
        option.dataset.ordered = String(item.ordered);
        option.dataset.received = String(item.received);
        option.dataset.stock = String(item.stock);
        option.dataset.storePrice = item.store_price ?? '';
        option.dataset.unit = item.unit || '';

        productSelect.appendChild(option);
    });

    productInfo.textContent = 'Only products belonging to the selected purchase order are shown.';

    if (preferredProductId) {
        const match = Array.from(productSelect.options).find(
            option => option.value === preferredProductId
        );

        if (match) {
            productSelect.value = preferredProductId;
            updateReceiveQuantityLimit();
        }
        preferredProductId = '';
    }
}

function updateReceiveQuantityLimit() {
    const productSelect = document.getElementById('receiveProductId');
    const quantityInput = document.getElementById('receiveQuantity');
    const productInfo = document.getElementById('receiveProductInfo');
    const quantityInfo = document.getElementById('receiveQuantityInfo');
    const option = productSelect.options[productSelect.selectedIndex];

    syncReceiveStorePrice();
    quantityInput.value = '';
    quantityInput.setCustomValidity('');

    if (!option || !option.value) {
        quantityInput.disabled = true;
        quantityInput.max = '';
        quantityInfo.textContent = '';
        return;
    }

    const remaining = Number(option.dataset.remaining || 0);
    const ordered = Number(option.dataset.ordered || 0);
    const received = Number(option.dataset.received || 0);
    const stock = Number(option.dataset.stock || 0);
    const unit = option.dataset.unit || '';

    quantityInput.disabled = false;
    quantityInput.min = '1';
    quantityInput.max = String(remaining);
    quantityInput.step = '1';
    quantityInput.placeholder = 'Enter quantity';

    productInfo.textContent =
        `Ordered: ${ordered} ${unit} | Already received: ${received} ${unit} | Current stock: ${stock} ${unit}`;
    quantityInfo.textContent = '';
}

function syncReceiveStorePrice() {
    const isStore = document.getElementById('stockDestination').value === 'store';
    const product = document.getElementById('receiveProductId').selectedOptions[0];
    const priceInput = document.getElementById('receiveStorePrice');
    const currentPrice = product?.dataset.storePrice;

    document.getElementById('receiveStorePriceGroup').hidden = !isStore;
    priceInput.disabled = !isStore || !product?.value;
    priceInput.value = '';
    priceInput.placeholder = priceInput.disabled ? 'Select a product first' : (
        currentPrice ? 'Current price: \u20B1' + Number(currentPrice).toFixed(2) : 'Enter store price'
    );
}

function closeReceiveModal() {
    document.getElementById('receiveModal').style.display = 'none';
}

document.getElementById('stockDestination')
    .addEventListener('change', syncReceiveStorePrice);

document.getElementById('receivePurchaseOrderId')
    .addEventListener('change', loadProductsForPurchaseOrder);

document.getElementById('receiveProductId')
    .addEventListener('change', updateReceiveQuantityLimit);

document.getElementById('receiveQuantity')
    .addEventListener('input', function () {
        const max = Number(this.max);
        const value = Number(this.value);
        this.setCustomValidity(max > 0 && value > max
            ? `Quantity exceeds the allowed amount.`
            : '');
    });

document.getElementById('receiveStockForm')
    .addEventListener('submit', function (event) {
        const poId = document.getElementById('receivePurchaseOrderId').value;
        const productId = document.getElementById('receiveProductId').value;
        const quantityInput = document.getElementById('receiveQuantity');
        const quantity = Number(quantityInput.value);
        const max = Number(quantityInput.max);

        if (!poId || !productId || quantity < 1 || quantity > max) {
            event.preventDefault();
            alert('Select a purchase order and one of its products. The quantity exceeds the allowed amount.');
        }
    });

/* CONSUMABLE MANAGEMENT */

function setConsumableCategory(value) {
    const select = document.getElementById('consumable_category_select');
    const customInput = document.getElementById('consumable_custom_category');
    const categoryInput = document.getElementById('consumable_category');
    const known = [...select.options].some(option => option.value === value && option.value !== '__other__');

    select.value = known ? value : value ? '__other__' : '';
    customInput.hidden = select.value !== '__other__';
    customInput.required = select.value === '__other__';
    customInput.value = select.value === '__other__' ? value : '';
    categoryInput.value = select.value === '__other__' ? customInput.value : select.value;
}

function updateConsumableCategory() {
    const select = document.getElementById('consumable_category_select');
    const customInput = document.getElementById('consumable_custom_category');
    const categoryInput = document.getElementById('consumable_category');
    const isCustom = select.value === '__other__';

    customInput.hidden = !isCustom;
    customInput.required = isCustom;
    categoryInput.value = isCustom ? customInput.value.trim() : select.value;
}

function openAddConsumableForm() {
    const modal = document.getElementById('consumableFormModal');
    const form = document.getElementById('consumableForm');

    form.action = @json(route('consumables.store'));
    document.getElementById('consumableMethodContainer').innerHTML = '';
    document.getElementById('consumableFormTitle').innerHTML =
        '<i class="fa-solid fa-plus"></i> Add Consumable';
    document.getElementById('consumableSaveText').innerText = 'Add Consumable';

    document.getElementById('consumable_name').value = '';
    setConsumableCategory('');
    document.getElementById('consumable_unit').value = 'pcs';
    updateConsumableUnitLabels();
    document.getElementById('consumable_stock').value = '0';
    document.getElementById('consumable_minimum_stock').value = '0';
    document.getElementById('consumable_price').value = '0';
    document.getElementById('consumable_truck_load_price').value = '';
    document.getElementById('consumable_truck_load_quantity').value = '';

    modal.style.display = 'flex';
}

function openEditConsumableForm(consumable) {
    const modal = document.getElementById('consumableFormModal');
    const form = document.getElementById('consumableForm');

    form.action = @json(url('/inventory-management/consumables')) + '/' +
        encodeURIComponent(consumable.id);

    document.getElementById('consumableMethodContainer').innerHTML =
        '<input type="hidden" name="_method" value="PUT">';

    document.getElementById('consumableFormTitle').innerHTML =
        '<i class="fa-solid fa-pen"></i> Edit Consumable';
    document.getElementById('consumableSaveText').innerText = 'Save Changes';

    document.getElementById('consumable_name').value = consumable.name ?? '';
    setConsumableCategory(consumable.category ?? '');
    document.getElementById('consumable_unit').value = consumable.unit ?? 'pcs';
    updateConsumableUnitLabels();
    document.getElementById('consumable_stock').value = consumable.stock ?? '0';
    document.getElementById('consumable_minimum_stock').value = consumable.minimum_stock ?? '0';
    document.getElementById('consumable_price').value = consumable.price ?? '0';
    document.getElementById('consumable_truck_load_price').value = consumable.truck_load_price ?? '';
    document.getElementById('consumable_truck_load_quantity').value = consumable.truck_load_quantity ?? '';

    modal.style.display = 'flex';
}

function closeConsumableForm() {
    document.getElementById('consumableFormModal').style.display = 'none';
}

function updateConsumableUnitLabels() {
    const unitSelect = document.getElementById('consumable_unit');
    const selectedOption = unitSelect.options[unitSelect.selectedIndex];
    const unitSymbol = selectedOption.dataset.unitSymbol || unitSelect.value;
    const priceUnit = selectedOption.dataset.priceUnit || selectedOption.text;

    document.getElementById('consumableStockLabel').textContent = `Current Stock (${unitSymbol})`;
    document.getElementById('consumableMinimumStockLabel').textContent = `Minimum Stock (${unitSymbol})`;
    document.getElementById('consumablePriceLabel').textContent = `Price per ${priceUnit}`;
    document.getElementById('consumableTruckLoadQuantityLabel').textContent = `Units per Truck Load (${unitSymbol})`;
    document.getElementById('consumableTruckLoadQuantityHelp').textContent =
        `Enter how many ${priceUnit} fit in one truckload. Required when a truckload price is set.`;
    document.getElementById('consumableUnitHelp').textContent =
        `Stock and price are recorded per ${priceUnit}.`;
}

document.getElementById('consumable_unit').addEventListener('input', updateConsumableUnitLabels);
document.getElementById('consumable_unit').addEventListener('change', updateConsumableUnitLabels);

function filterConsumables(value) {
    const terms = ProductSearch.terms(value);
    const rows = document.querySelectorAll('#consumableTable tbody tr');

    rows.forEach(row => {
        row.style.display = ProductSearch.matches(terms, row.textContent) ? '' : 'none';
    });
}

window.addEventListener('click', function (event) {
    const receiveModal = document.getElementById('receiveModal');
    const consumableFormModal = document.getElementById('consumableFormModal');

    if (event.target === receiveModal) closeReceiveModal();
    if (event.target === consumableFormModal) closeConsumableForm();
});

</script>


</body>
</html>
