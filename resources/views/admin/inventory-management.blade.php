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
        .selling-units-card { border:1px solid #d7e8dc; background:#f8fcf9; border-radius:10px; padding:14px; }
        .measurement-units-card { border:1px solid #d7e8dc; background:#f8fcf9; border-radius:10px; padding:14px; margin-bottom:15px; }
        .unit-entry-card { border:1px solid #cbd8ce; background:#fff; border-radius:9px; padding:12px; margin-top:10px; }
        .unit-entry-heading { display:flex; justify-content:space-between; align-items:center; margin-bottom:10px; }
        .unit-entry-heading strong { color:#21452c; }
        .unit-entry-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
        .unit-entry-grid label { display:grid; gap:5px; font-size:12px; font-weight:600; }
        .unit-entry-grid input, .unit-entry-grid select { width:100%; box-sizing:border-box; padding:9px; border:1px solid #cbd8ce; border-radius:7px; }
        .unit-entry-bulk { display:flex !important; align-items:center; gap:7px; margin-top:9px; }
        .unit-entry-bulk input { width:auto; }
        .legacy-unit-fields { display:none !important; }
        .unit-calculation-panel { display:grid; gap:12px; margin-top:16px; padding-top:16px; border-top:1px solid #d7e8dc; }
        .unit-calculation-panel header { display:grid; gap:4px; }
        .unit-calculation-panel small { color:#536458; }
        .board-dimensions { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,115px),1fr)); gap:10px; }
        .board-dimensions label { display:grid; gap:5px; font-size:13px; font-weight:600; }
        .board-dimensions input { box-sizing:border-box; min-width:0; width:100%; padding:9px; border:1px solid #bdcabe; border-radius:7px; font:inherit; font-weight:400; }
        .board-length-permission { display:flex; align-items:center; gap:8px; font-size:14px; cursor:pointer; }
        .board-length-permission input { width:16px; height:16px; margin:0; flex:none; accent-color:#21733a; }
        .unit-calculation-panel output { padding:10px 12px; border-radius:6px; background:#eef6f0; color:#204c30; font-weight:600; }
        .legacy-calculation-method { display:none !important; }
        .legacy-calculation-fields { display:none !important; }
        .selling-units-heading { display:flex; justify-content:space-between; gap:12px; align-items:flex-start; margin-bottom:12px; }
        .selling-units-heading label { margin-bottom:4px; }
        .selling-units-heading small, .selling-units-card > small { display:block; color:#66756a; font-size:12px; }
        .add-selling-unit-btn { border:0; background:#21733a; color:#fff; border-radius:6px; padding:8px 10px; cursor:pointer; white-space:nowrap; }
        .selling-unit-row { display:grid; grid-template-columns:1fr 1.2fr .8fr 1fr auto auto; gap:7px; margin-bottom:8px; align-items:center; }
        .selling-unit-row input { min-width:0; }
        .calculation-fields-configuration { margin-top:12px; padding:10px; background:#fff; border:1px solid #d7e8dc; border-radius:8px; }
        .calculation-fields-configuration > small { display:block; color:#66756a; margin:4px 0 8px; }
        .calculation-field-row { display:grid; grid-template-columns:1fr 130px; gap:8px; align-items:center; margin:6px 0; font-weight:normal; }
        .calculation-field-row input[type="number"] { padding:7px; }
        .remove-selling-unit-btn { border:0; color:#b42318; background:#fee4e2; border-radius:6px; font-size:20px; width:34px; height:34px; cursor:pointer; }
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
        .receive-help-text:not([hidden]) { display:block; margin-top:7px; color:#666; font-size:12px; }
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

        .alert-success, .alert-error {
            padding:12px 16px; margin:15px 0; border-radius:7px;
        }
        .alert-success { background:#d4edda; color:#155724; }
        .alert-error { background:#f8d7da; color:#721c24; }
        @media(max-width:700px) {
            .measurement-units-card .selling-units-heading { flex-wrap:wrap; }
            .consumable-form-row { grid-template-columns:1fr; }
            .selling-unit-row { grid-template-columns:1fr 1fr; }
            .unit-entry-grid { grid-template-columns:1fr; }
            .consumable-section-header {
                flex-direction:column; align-items:stretch;
            }
        }
    </style>
</head>

<body class="admin-workspace dashboard-theme">
@include('partials.workspace.sidebar')

<div class="main admin-page">
    <x-admin-page-header title="Inventory Management" subtitle="Track stock, consumables, and warehouse transfers." />

    <div class="admin-page-toolbar">
        <form class="admin-page-search" method="GET" action="{{ route('inventory.management') }}" role="search">
            <input type="search" name="search" value="{{ request('search') }}" placeholder="Search products" aria-label="Search products"
                   autocomplete="off" maxlength="255" data-product-suggestions="{{ route('inventory.product-suggestions') }}" data-submit-suggestion>
        </form>
    </div>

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

    <div class="inventory-stock-actions">
        @moduleRoute('admin', 'inventory.losses.store')
            @include('admin.partials.inventory-loss-form')
        @endmoduleRoute
        @moduleRoute('admin', 'inventory.updateStock')
            <button type="button" class="admin-page-action" data-open-receive>
                <i class="fa-solid fa-plus" aria-hidden="true"></i> Receive Stock
            </button>
        @endmoduleRoute
    </div>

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
                           aria-controls="consumableTable">
                @endif
                @moduleRoute('admin', 'consumables.store')
                    <button type="button" class="add-consumable-btn" data-add-consumable>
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
                        if ($consumable->stock === null) {
                            $consumableStatus = 'Visual check';
                            $consumableClass = '';
                        } elseif ($consumable->stock <= 0) {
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
                        <td><strong class="{{ $consumableClass }}">{{ $consumable->stock === null ? 'Not counted' : number_format((float)$consumable->stock, 3) }}</strong></td>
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
                                            data-edit-consumable="{{ $consumable->toJson() }}">
                                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                                    </button>
                                @endmoduleRoute
                                @moduleRoute('admin', 'consumables.toggle-status')
                                    <form action="{{ route('consumables.toggle-status', $consumable->id) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="consumable-toggle-btn" title="{{ $consumable->is_active ? 'Deactivate' : 'Activate' }}"
                                                aria-label="{{ $consumable->is_active ? 'Deactivate' : 'Activate' }} {{ $consumable->name }}"
                                                data-confirm-consumable="{{ $consumable->is_active ? 'Deactivate this consumable?' : 'Activate this consumable?' }}">
                                            <i class="fa-solid {{ $consumable->is_active ? 'fa-ban' : 'fa-check' }}" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @endmoduleRoute
                                @moduleRoute('admin', 'consumables.delete')
                                    <form action="{{ route('consumables.delete', $consumable->id) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="consumable-delete-btn" title="Delete" aria-label="Delete {{ $consumable->name }}"
                                                data-confirm-consumable="Permanently delete this consumable?">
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
                                <button type="button" class="add-consumable-btn" style="margin-top:10px;" data-add-consumable>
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
@include('admin.partials.receive-stock')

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
                <select id="consumable_category_select">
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
                <input type="text" id="consumable_custom_category" placeholder="Enter category" hidden>
            </div>

            <div class="measurement-units-card">
                <div class="selling-units-heading">
                    <div>
                        <label>Units of measurement</label>
                        <small>Additional selling units draw from the main inventory.</small>
                    </div>
                    <button type="button" class="add-selling-unit-btn" id="addMeasurementUnit"><i class="fa-solid fa-plus"></i> Add a unit of measurement</button>
                </div>
                <div id="unitEntriesRows"></div>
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
                        <option value="truckload">Truckload</option>
                        <option value="roll">Rolls</option>
                        <option value="sheet">Sheets</option>
                        <option value="board_feet">Board feet (bf)</option>
                        <option value="pair">Pairs</option>
                        <option value="set">Sets</option>
                    </select>
                </div>
                <div class="consumable-form-group">
                    <label for="consumable_stock" id="consumableStockLabel">Current Stock (pcs)</label>
                    <input type="number" name="stock" id="consumable_stock" min="0" step="0.001">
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
            <div class="consumable-form-group legacy-calculation-method" style="border:1px solid #d7e8dc;background:#f8fcf9;border-radius:10px;padding:14px;">
                <label for="consumable_calculation_type">Calculation Method</label>
                <select id="consumable_calculation_type" disabled>
                    <option value="manual">Manual quantity × price</option>
                    <option value="wood_board_feet">Wood / lumber — board feet</option>
                    <option value="volume">Sand, gravel, cement — cubic volume</option>
                    <option value="roofing_sheets">Roofing sheets — area ÷ sheet coverage</option>
                    <option value="area">Tiles, paint, flooring — area</option>
                </select>
                <small>Choose how the customer’s requested amount is priced.</small>
            </div>
            <div id="calculationFieldsConfiguration" class="calculation-fields-configuration legacy-calculation-fields" hidden>
                <strong>Customer-editable values</strong>
                <small>Select one or more values customers may change. Unselected values use the fixed default.</small>
                <div id="calculationFieldsRows"></div>
            </div>
            <input type="hidden" name="is_customizable" id="consumable_is_customizable_value" value="0">
            <p id="consumableUnitHelp" role="status" aria-live="polite" style="margin:0 0 15px;color:#666;font-size:13px;">
                Stock and price are recorded per pcs.
            </p>

            <div class="consumable-form-actions">
                <button type="button" class="consumable-cancel-btn" data-close-consumable>Cancel</button>
                <button type="submit" class="consumable-save-btn">
                    <i class="fa-solid fa-save"></i> <span id="consumableSaveText">Add Consumable</span>
                </button>
            </div>
        </form>
    </div>
</div>

@include('partials.product-search')
<script nonce="{{ Vite::cspNonce() }}" src="{{ asset('js/admin-receive-stock.js') }}?v={{ filemtime(public_path('js/admin-receive-stock.js')) }}"></script>
<script nonce="{{ Vite::cspNonce() }}">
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
    document.getElementById('consumable_calculation_type').value = 'manual';
    calculationFieldState = { editable: [], defaults: {} };
    updateConsumableCalculationSettings();
    resetUnitEntries();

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
    document.getElementById('consumable_calculation_type').value = consumable.calculation_type ?? 'manual';
    calculationFieldState = {
        editable: consumable.calculation_fields || [],
        defaults: consumable.calculation_defaults || {},
    };
    updateConsumableCalculationSettings();
    setUnitEntries(consumable);

    modal.style.display = 'flex';
}

function closeConsumableForm() {
    document.getElementById('consumableFormModal').style.display = 'none';
}

function updateConsumableCalculationSettings() {
    const type = document.getElementById('consumable_calculation_type').value;
    const customizable = type !== 'manual';
    const descriptions = {
        manual: 'Manual pricing keeps the customer quantity fixed.',
        wood_board_feet: 'Customers can edit length, width, and thickness. The system calculates board feet.',
        volume: 'Customers can edit length, width, and depth. The system calculates cubic volume.',
        roofing_sheets: 'Customers can edit roof dimensions, sheet coverage, and waste allowance.',
        area: 'Customers can edit length and width. The system calculates square area.',
    };
    document.getElementById('consumable_is_customizable_value').value = customizable ? '1' : '0';
    renderCalculationFields(type);
}

function calculationFieldDefinitions(type) {
    return {
        wood_board_feet: [['length', 'Length', 10], ['width', 'Width', 2], ['thickness', 'Thickness', 1]],
        volume: [['length', 'Length', 1], ['width', 'Width', 1], ['depth', 'Depth', 1]],
        area: [['length', 'Length', 1], ['width', 'Width', 1]],
        roofing_sheets: [['roof_length', 'Roof length', 5], ['slope_length', 'Slope length', 4], ['sheet_coverage', 'Sheet coverage', 1.8], ['waste_percentage', 'Waste allowance (%)', 10]],
    }[type] || [];
}

function renderCalculationFields(type) {
    const container = document.getElementById('calculationFieldsConfiguration');
    const rows = document.getElementById('calculationFieldsRows');
    const definitions = calculationFieldDefinitions(type);
    rows.replaceChildren();
    container.hidden = definitions.length === 0;
    if (!definitions.length) return;
    const editable = calculationFieldState.editable.length
        ? calculationFieldState.editable
        : definitions.map(([key]) => key);
    definitions.forEach(([key, label, fallback]) => {
        const row = document.createElement('label');
        row.className = 'calculation-field-row';
        const checked = editable.includes(key) ? 'checked' : '';
        const value = calculationFieldState.defaults[key] ?? fallback;
        row.innerHTML = '<span><input type="checkbox" name="editable_fields[]" value="' + key + '" ' + checked + '> Customer can edit ' + label + '</span>'
            + '<input name="calculation_defaults[' + key + ']" type="number" min="0.001" step="0.001" value="' + value + '" aria-label="Default ' + label + '">';
        rows.appendChild(row);
    });
}

document.getElementById('consumable_calculation_type').addEventListener('change', updateConsumableCalculationSettings);

function updateConsumableUnitLabels() {
    const unitSelect = document.getElementById('consumable_unit');
    const selectedOption = unitSelect.options[unitSelect.selectedIndex];
    const unitSymbol = selectedOption.dataset.unitSymbol || unitSelect.value;
    const priceUnit = selectedOption.dataset.priceUnit || selectedOption.text;

    document.getElementById('consumableStockLabel').textContent = `Current Stock (${unitSymbol})`;
    document.getElementById('consumableMinimumStockLabel').textContent = `Minimum Stock (${unitSymbol})`;
    document.getElementById('consumablePriceLabel').textContent = `Price per ${priceUnit}`;
    document.getElementById('consumableUnitHelp').textContent =
        `Stock and price are recorded per ${priceUnit}.`;
}

document.getElementById('consumable_unit').closest('.consumable-form-row')?.classList.add('legacy-unit-fields');
document.getElementById('consumable_minimum_stock').closest('.consumable-form-row')?.classList.add('legacy-unit-fields');

let sellingUnitIndex = 0;
let unitEntryIndex = 0;

function unitEntryRow(entry = {}, index = unitEntryIndex++) {
    const row = document.createElement('div');
    row.className = 'unit-entry-card';
    const unitSelect = document.getElementById('consumable_unit').cloneNode(true);
    unitSelect.id = '';
    unitSelect.name = 'unit_entries[' + index + '][unit]';
    unitSelect.value = entry.unit || document.getElementById('consumable_unit').value || 'pcs';
    const isMain = index === 0;
    if (!isMain && entry.unit !== 'board_feet') unitSelect.querySelector('[value="board_feet"]').remove();
    row.innerHTML = '<div class="unit-entry-heading"><strong>' + (isMain ? 'Main inventory unit' : 'Additional inventory unit') + '</strong>'
        + (isMain ? '' : '<button type="button" class="remove-selling-unit-btn" title="Remove unit" aria-label="Remove unit">&times;</button>') + '</div>'
        + '<div class="unit-entry-grid"><label>Unit of measurement</label>'
        + (isMain
            ? '<label>Current stock (optional) <input name="unit_entries[' + index + '][stock]" type="number" min="0" step="0.001" value="' + (entry.stock ?? '') + '" placeholder="Leave blank for visual checks"></label>'
                + '<label>Minimum stock <input name="unit_entries[' + index + '][minimum_stock]" type="number" min="0" step="0.001" value="' + (entry.minimum_stock ?? 0) + '"></label>'
                + '<label>Price per unit <input name="unit_entries[' + index + '][price]" type="number" min="0" step="0.01" value="' + (entry.price ?? 0) + '" required></label>'
            : '<label>Price per unit <input name="unit_entries[' + index + '][price]" type="number" min="0" step="0.01" value="' + (entry.price ?? 0) + '" required></label>'
                + '<label>Reduces main stock by <input name="unit_entries[' + index + '][stock_multiplier]" type="number" min="0.000001" step="0.000001" value="' + (entry.stock_multiplier ?? 1) + '" required></label>') + '</div>'
        + (isMain ? '' : '<label class="unit-entry-bulk"><input name="unit_entries[' + index + '][is_bulk]" type="checkbox" value="1" ' + (entry.is_bulk ? 'checked' : '') + '> Offer this unit as a bulk-buy option</label>');
    row.querySelector('.unit-entry-grid label').appendChild(unitSelect);
    if (!isMain) {
        const bulk = row.querySelector('.unit-entry-bulk input');
        const price = row.querySelector('[name$="[price]"]').parentElement;
        const size = row.querySelector('[name$="[stock_multiplier]"]').parentElement;
        const updateBulkLabels = () => {
            price.firstChild.textContent = bulk.checked ? 'Price per bulk pack ' : 'Price per unit ';
            size.firstChild.textContent = bulk.checked ? 'Bulk size (main inventory units per pack) ' : 'Reduces main stock by ';
        };
        bulk.addEventListener('change', updateBulkLabels);
        updateBulkLabels();
    }
    renderUnitCalculationPanel(row, index, entry);
    unitSelect.addEventListener('change', () => {
        renderUnitCalculationPanel(row, index, {});
        syncLegacyUnitFields();
    });
    row.querySelector('.remove-selling-unit-btn')?.addEventListener('click', () => {
        if (document.querySelectorAll('#unitEntriesRows .unit-entry-card').length > 1) {
            row.remove();
            syncLegacyUnitFields();
        }
    });
    row.querySelectorAll('input, select').forEach(input => input.addEventListener('input', syncLegacyUnitFields));
    return row;
}

function renderUnitCalculationPanel(row, index, entry = {}) {
    row.querySelector('.unit-calculation-panel')?.remove();
    const unit = row.querySelector('select')?.value;
    const priceLabel = row.querySelector('[name$="[price]"]').parentElement;
    if (index !== 0 || unit !== 'board_feet') {
        priceLabel.firstChild.textContent = row.querySelector('.unit-entry-bulk input')?.checked ? 'Price per bulk pack ' : 'Price per unit ';
        return;
    }
    priceLabel.firstChild.textContent = 'Price per board foot ';
    const fields = ['width', 'depth', 'length'];
    const defaults = entry.calculation_defaults || {};
    const editable = entry.calculation_fields ?? [];
    const labels = { width: 'Width (inches)', depth: 'Thickness (inches)', length: 'Length (feet)' };
    const panel = document.createElement('div');
    panel.className = 'unit-calculation-panel';
    panel.innerHTML = '<header><strong>Board feet calculation</strong><small>Width × thickness × length ÷ 12</small></header>';
    const dimensions = document.createElement('div');
    dimensions.className = 'board-dimensions';
    fields.forEach(field => {
        const label = document.createElement('label');
        label.textContent = labels[field];
        const input = document.createElement('input');
        Object.assign(input, {type:'number', min:'0.001', max:'1000000', step:'0.001', required:true,
            name:'unit_entries[' + index + '][calculation_defaults][' + field + ']', value:defaults[field] ?? 1});
        input.dataset.boardDimension = '';
        label.appendChild(input);
        dimensions.appendChild(label);
    });
    panel.appendChild(dimensions);
    const permission = document.createElement('label');
    permission.className = 'board-length-permission';
    const checkbox = document.createElement('input');
    Object.assign(checkbox, {type:'checkbox', name:'unit_entries[' + index + '][editable_fields][]', value:'length', checked:editable.includes('length')});
    permission.append(checkbox, 'Allow customer to change length (feet)');
    panel.appendChild(permission);
    const type = document.createElement('input');
    type.type = 'hidden'; type.name = 'unit_entries[' + index + '][calculation_type]'; type.value = 'board_feet';
    panel.appendChild(type);
    panel.appendChild(document.createElement('output'));
    row.appendChild(panel);
}

function addUnitEntry(entry = {}) {
    document.getElementById('unitEntriesRows').appendChild(unitEntryRow(entry));
    syncLegacyUnitFields();
}

document.getElementById('addMeasurementUnit').addEventListener('click', () => {
    const rows = document.getElementById('unitEntriesRows');
    const used = new Set([...rows.querySelectorAll('select')].map(select => select.value));
    const options = [...document.getElementById('consumable_unit').options].filter(option => option.value !== 'board_feet');
    const next = options.find(option => option.value === 'pack' && !used.has(option.value))
        || options.find(option => !used.has(option.value));
    if (!next || used.size >= 20 || rows.children.length >= 20) {
        alert('A consumable can have up to 20 different units.');
        return;
    }
    addUnitEntry({unit: next.value});
    rows.lastElementChild.querySelector('select').focus();
});

function resetUnitEntries() {
    const rows = document.getElementById('unitEntriesRows');
    rows.replaceChildren();
    unitEntryIndex = 0;
    addUnitEntry({unit: 'pcs', stock: '', minimum_stock: 0, price: 0});
}

function setUnitEntries(consumable) {
    const rows = document.getElementById('unitEntriesRows');
    rows.replaceChildren();
    unitEntryIndex = 0;
    const entries = [{
        unit: consumable.unit || 'pcs',
        stock: consumable.stock ?? '',
        minimum_stock: consumable.minimum_stock ?? 0,
        price: consumable.price ?? 0,
        calculation_type: consumable.calculation_type === 'wood_board_feet' ? 'board_feet' : consumable.calculation_type,
        calculation_fields: consumable.calculation_fields || [],
        calculation_defaults: consumable.calculation_defaults || {},
    }, ...(consumable.selling_units || [])
        .filter(unit => String(unit.code || '').toLowerCase() !== String(consumable.unit || '').toLowerCase())
        .map(unit => ({
            unit: unit.code,
            price: unit.price ?? 0,
            stock_multiplier: unit.stock_multiplier ?? 1,
            is_bulk: unit.is_bulk,
            calculation_type: unit.calculation_type,
            calculation_fields: unit.calculation_fields || [],
            calculation_defaults: unit.calculation_defaults || {},
        }))];
    entries.forEach(addUnitEntry);
}

function syncLegacyUnitFields() {
    const first = document.querySelector('#unitEntriesRows .unit-entry-card');
    if (!first) return;
    const unit = first.querySelector('select')?.value || 'pcs';
    const values = first.querySelectorAll('input[type="number"]');
    document.getElementById('consumable_unit').value = unit;
    document.getElementById('consumable_stock').value = values[0]?.value ?? '';
    document.getElementById('consumable_minimum_stock').value = values[1]?.value || 0;
    document.getElementById('consumable_price').value = values[2]?.value || 0;
    document.querySelectorAll('#unitEntriesRows .unit-entry-card').forEach(row => {
        const saleUnit = row.querySelector('select').value;
        const factor = row.querySelector('[name$="[stock_multiplier]"]');
        if (factor) factor.parentElement.firstChild.textContent = unit + ' per ' + (saleUnit === 'board_feet' ? 'board foot' : saleUnit) + ' ';
        const output = row.querySelector('.unit-calculation-panel output');
        if (!output) return;
        const dims = [...row.querySelectorAll('[data-board-dimension]')].map(input => input.valueAsNumber);
        const feet = Math.round(dims.reduce((a, b) => a * b, 1) / 12 * 1000) / 1000;
        const rate = row.querySelector('[name$="[price]"]').valueAsNumber;
        output.textContent = dims.every(value => value > 0) && rate >= 0 && Number.isFinite(feet * rate)
            ? feet + ' bf per board · ₱' + (feet * rate).toFixed(2) + ' per board'
            : 'Enter all dimensions and a price to see the result.';
    });
    updateConsumableUnitLabels();
}

document.getElementById('unitEntriesRows').addEventListener('input', syncLegacyUnitFields);

function sellingUnitRow(unit = {}, index = sellingUnitIndex++) {
    const row = document.createElement('div');
    row.className = 'selling-unit-row';
    row.innerHTML = `<input name="selling_units[${index}][code]" value="${escapeHtml(unit.code || '')}" placeholder="Code (kg, m3, bag)" required>
        <input name="selling_units[${index}][label]" value="${escapeHtml(unit.label || '')}" placeholder="Customer label" required>
        <input name="selling_units[${index}][price]" type="number" min="0" step="0.01" value="${unit.price ?? ''}" placeholder="Price" required>
        <input name="selling_units[${index}][stock_multiplier]" type="number" min="0.000001" step="0.000001" value="${unit.stock_multiplier ?? 1}" placeholder="Base units used" required>
        <label title="Show this unit as an optional bulk-buy choice"><input name="selling_units[${index}][is_bulk]" type="checkbox" value="1" ${unit.is_bulk ? 'checked' : ''}> Bulk</label>
        <button type="button" class="remove-selling-unit-btn" title="Remove unit" aria-label="Remove unit">&times;</button>`;
    row.querySelector('.remove-selling-unit-btn').addEventListener('click', () => {
        if (document.querySelectorAll('.selling-unit-row').length > 1) row.remove();
    });
    return row;
}

function escapeHtml(value) {
    return String(value).replace(/[&<>'"]/g, character => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[character]));
}

function resetSellingUnits() {
    const rows = document.getElementById('sellingUnitsRows');
    rows.replaceChildren();
    sellingUnitIndex = 0;
}

function setSellingUnits(units) {
    const rows = document.getElementById('sellingUnitsRows');
    rows.replaceChildren();
    sellingUnitIndex = 0;
    const baseCode = String(document.getElementById('consumable_unit').value || '').toLowerCase();
    units.filter(unit => String(unit.code || '').toLowerCase() !== baseCode).forEach(addSellingUnitRow);
}

function addSellingUnitRow(unit = {}) {
    document.getElementById('sellingUnitsRows').appendChild(sellingUnitRow(unit));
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
    const consumableModal = document.getElementById('consumableModal');
    const consumableFormModal = document.getElementById('consumableFormModal');

    if (event.target === consumableModal) closeConsumableModal();
    if (event.target === consumableFormModal) closeConsumableForm();
});

document.querySelector('[aria-controls="consumableTable"]')?.addEventListener('input', event => filterConsumables(event.currentTarget.value));
document.getElementById('consumable_category_select').addEventListener('change', updateConsumableCategory);
document.getElementById('consumable_custom_category').addEventListener('input', updateConsumableCategory);
document.querySelector('[data-close-consumable]').addEventListener('click', closeConsumableForm);
document.querySelectorAll('[data-add-consumable]').forEach(button => button.addEventListener('click', openAddConsumableForm));
document.querySelectorAll('[data-edit-consumable]').forEach(button => {
    button.addEventListener('click', () => openEditConsumableForm(JSON.parse(button.dataset.editConsumable)));
});
document.querySelectorAll('[data-confirm-consumable]').forEach(button => {
    button.addEventListener('click', event => {
        if (!confirm(button.dataset.confirmConsumable)) event.preventDefault();
    });
});
</script>


</body>
</html>
