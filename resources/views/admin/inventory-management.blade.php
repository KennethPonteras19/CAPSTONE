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
        .consumable-section-header p { margin:5px 0 0; color:#777; }
        .consumable-manage-btn, .add-consumable-btn, .consumable-save-btn {
            background:#218838; color:white; border:0; padding:11px 16px;
            border-radius:7px; cursor:pointer;
        }
        .consumable-manage-btn:hover, .add-consumable-btn:hover,
        .consumable-save-btn:hover { background:#1b7030; }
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

        .consumable-modal, .consumable-form-modal {
            display:none; position:fixed; inset:0; background:rgba(0,0,0,.55);
            justify-content:center; align-items:center; z-index:10000;
            padding:15px; box-sizing:border-box;
        }
        .consumable-form-modal { z-index:11000; }
        .consumable-modal-content, .consumable-form-content {
            background:white; max-width:95%; max-height:90vh; overflow-y:auto;
            padding:25px; border-radius:12px; box-sizing:border-box;
        }
        .consumable-modal-content { width:1000px; }
        .consumable-form-content { width:600px; }
        .consumable-modal-header {
            display:flex; justify-content:space-between; align-items:center;
            margin-bottom:20px;
        }
        .consumable-modal-header h2 { margin:0; }
        .consumable-close-btn {
            background:transparent; border:0; font-size:24px; cursor:pointer; color:#555;
        }
        .consumable-modal-top {
            display:flex; justify-content:space-between; align-items:center;
            margin-bottom:15px; gap:10px;
        }
        .consumable-search { flex:1; }
        .consumable-search input {
            width:100%; box-sizing:border-box; padding:10px 12px;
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
        .receive-help-text:not([hidden]) { display:block; margin-top:7px; color:#666; font-size:12px; }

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
            .consumable-form-row { grid-template-columns:1fr; }
            .consumable-modal-top, .consumable-section-header {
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
        <button type="button" class="admin-page-action" data-open-receive>
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Receive Stock
        </button>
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

    @moduleRoute('admin', 'inventory.losses.store')
        @include('admin.partials.inventory-loss-form')
    @endmoduleRoute

    <!-- REGULAR PRODUCTS -->
    <div class="table-container">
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
                        if ($product->isPricePending()) {
                            $status = 'Price pending';
                            $class = 'status-low';
                        } elseif ($product->stock <= 0) {
                            $status = 'Out of Stock';
                            $class = 'status-low';
                        } elseif ($product->stock <= ($product->reorder_threshold ?? 5)) {
                            $status = 'Low Stock';
                            $class = 'status-low';
                        } else {
                            $status = 'In Stock';
                            $class = 'status-ok';
                        }
                    @endphp
                    <tr>
                        <td>{{ $product->name }}</td>
                        <td>{{ $product->category ?? 'N/A' }}</td>
                        <td><strong>{{ $product->boxStockLabel() ?? trim($product->stock.' '.$product->stock_unit) }}</strong></td>
                        <td class="{{ $class }}">{{ $status }}</td>
                        <td>{{ $product->updated_at ? $product->updated_at->format('M d, Y h:i A') : 'N/A' }}</td>
                        <td>
                            @if($product->stock <= ($product->reorder_threshold ?? 5))
                                <a class="receive-btn" href="{{ route('purchase.order', ['product_id' => $product->id]) }}" title="Create a purchase order for {{ $product->name }}">Repurchase</a>
                            @endif
                            <button
                                type="button"
                                class="receive-btn"
                                data-open-receive="{{ $product->id }}"
                            >
                                <i class="fa-solid fa-box"></i> Receive
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;">No products found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.table-pagination', ['paginator' => $products])

    <!-- CONSUMABLES SUMMARY -->
    <div class="consumable-section-header">
        <div><h2><i class="fa-solid fa-cubes"></i> Consumables</h2></div>
        <button type="button" class="consumable-manage-btn" onclick="openConsumableModal()">
            <i class="fa-solid fa-boxes-stacked"></i> Manage Consumables
        </button>
    </div>

    <div class="consumable-table-container">
        <table class="consumable-table">
            <thead>
                <tr>
                    <th>Consumable</th><th>Category</th><th>Stock</th>
                    <th>Unit</th><th>Status</th><th>Last Updated</th>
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
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center;padding:30px;">
                            No consumables added yet.
                            <br>
                            <button type="button" class="add-consumable-btn" style="margin-top:10px;"
                                onclick="openConsumableModal(); openAddConsumableForm();">
                                <i class="fa-solid fa-plus"></i> Add Consumable
                            </button>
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
</div>

<!-- RECEIVE STOCK MODAL -->
@include('admin.partials.receive-stock')

<!-- CONSUMABLE MANAGEMENT MODAL -->
<div id="consumableModal" class="consumable-modal">
    <div class="consumable-modal-content">
        <div class="consumable-modal-header">
            <h2><i class="fa-solid fa-cubes"></i> Consumables Management</h2>
            <button type="button" class="consumable-close-btn" onclick="closeConsumableModal()">&times;</button>
        </div>

        <div class="consumable-modal-top">
            <div class="consumable-search">
                <input type="text" id="consumableSearch" placeholder="Search consumable..." oninput="filterConsumables()">
            </div>
            <button type="button" class="add-consumable-btn" onclick="openAddConsumableForm()">
                <i class="fa-solid fa-plus"></i> Add Consumable
            </button>
        </div>

        <div style="overflow-x:auto;">
            <table class="consumable-table" id="consumableManagementTable">
                <thead>
                    <tr>
                        <th>Name</th><th>Category</th><th>Stock</th><th>Unit</th>
                        <th>Minimum</th><th>Price</th><th>Units per Truck Load</th><th>Truck Load Price</th><th>Status</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($consumables as $consumable)
                        <tr>
                            <td>{{ $consumable->name }}</td>
                            <td>{{ $consumable->category ?: '-' }}</td>
                            <td>{{ number_format((float)$consumable->stock, 3) }}</td>
                            <td>{{ $consumable->unit }}</td>
                            <td>{{ number_format((float)$consumable->minimum_stock, 3) }}</td>
                            <td>₱{{ number_format((float)$consumable->price, 2) }}</td>
                            <td>{{ $consumable->truck_load_quantity !== null ? number_format((float)$consumable->truck_load_quantity, 3).' '.$consumable->unit : '-' }}</td>
                            <td>{{ $consumable->truck_load_price !== null ? '₱'.number_format((float)$consumable->truck_load_price, 2) : '-' }}</td>
                            <td>
                                @if($consumable->is_active)
                                    <span class="consumable-status-active">Active</span>
                                @else
                                    <span class="consumable-status-inactive">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="consumable-actions">
                                    <button type="button" class="consumable-edit-btn" title="Edit"
                                        onclick='openEditConsumableForm(@json($consumable))'>
                                        <i class="fa-solid fa-pen"></i>
                                    </button>

                                    <form action="{{ route('consumables.toggle-status', $consumable->id) }}"
                                        method="POST" style="display:inline;">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="consumable-toggle-btn"
                                            title="{{ $consumable->is_active ? 'Deactivate' : 'Activate' }}"
                                            onclick="return confirm('{{ $consumable->is_active ? 'Deactivate this consumable?' : 'Activate this consumable?' }}')">
                                            @if($consumable->is_active)
                                                <i class="fa-solid fa-ban"></i>
                                            @else
                                                <i class="fa-solid fa-check"></i>
                                            @endif
                                        </button>
                                    </form>

                                    <form action="{{ route('consumables.delete', $consumable->id) }}"
                                        method="POST" style="display:inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="consumable-delete-btn" title="Delete"
                                            onclick="return confirm('Permanently delete this consumable?')">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" style="text-align:center;padding:30px;">No consumables found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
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

@include('partials.product-search')
<script src="{{ asset('js/admin-receive-stock.js') }}?v={{ filemtime(public_path('js/admin-receive-stock.js')) }}"></script>
<script>
/* CONSUMABLE MANAGEMENT */

function openConsumableModal() {
    document.getElementById('consumableModal').style.display = 'flex';
}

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

function closeConsumableModal() {
    document.getElementById('consumableModal').style.display = 'none';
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

function filterConsumables() {
    const terms = ProductSearch.terms(document.getElementById('consumableSearch').value);
    const rows = document.querySelectorAll('#consumableManagementTable tbody tr');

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

</script>


</body>
</html>
