
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Orders | TMTA POS</title>

    <link rel="stylesheet" href="{{ asset('css/sales.css') }}?v={{ filemtime(public_path('css/sales.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/table-pagination.css') }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    @include('admin.partials.assets')

    <style>
        .po-view-header,.product-header {
            display:flex;justify-content:space-between;align-items:center;gap:12px;
        }
        .product-header h3 { margin:0; }
        .add-btn,.search-btn,.view-btn,.ordered-btn,.cancel-btn-small,
        .add-product-btn,.remove-product-btn,.save-btn,.cancel-modal-btn {
            border:0;border-radius:7px;padding:10px 14px;color:white;cursor:pointer;
        }
        .add-btn,.save-btn { background:#218838; }
        .search-btn { background:#333; }
        .view-btn { background:#007bff; }
        .ordered-btn { background:#17a2b8; }
        .cancel-btn-small,.remove-product-btn { background:#dc3545; }
        .add-product-btn { background:#6c757d; }
        .cancel-modal-btn { background:#777; }
        .search-container.admin-page-toolbar { margin-bottom:20px;align-items:flex-end; }
        .search-container form { display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;min-width:0; }
        .po-filter-actions { display:flex;gap:10px;flex-wrap:wrap; }
        .admin-page .search-container :is(input, .search-btn, .admin-page-action) { height:46px;box-sizing:border-box;margin:0; }
        .po-filter-field { display:grid;gap:6px;min-width:0;font-weight:600; }
        .search-container input,.form-group input,.form-group select {
            box-sizing:border-box;padding:11px;border:1px solid #ccc;border-radius:7px;
        }
        .search-po { width:280px;max-width:100%; }
        .stats-container { display:grid;grid-template-columns:repeat(4,1fr);gap:15px;margin-bottom:25px; }
        .stat-card { background:white;border-radius:10px;padding:20px;box-shadow:0 2px 8px #00000014; }
        .stat-number { font-size:30px;font-weight:bold;margin-bottom:5px; }
        .stat-label { color:#555;font-size:14px; }
        .table-container { background:white;border-radius:10px;overflow-x:auto; }
        table { width:100%;border-collapse:collapse; }
        th { background:#f5f5f5;padding:14px;text-align:left;white-space:nowrap; }
        td { padding:13px;border-top:1px solid #eee; }
        .status { display:inline-block;padding:6px 10px;border-radius:20px;font-size:13px; }
        .status-pending { background:#fff3cd;color:#856404; }
        .status-ordered { background:#cce5ff;color:#004085; }
        .status-received { background:#d4edda;color:#155724; }
        .status-partial { background:#e2d9f3;color:#563d7c; }
        .status-cancelled { background:#f8d7da;color:#721c24; }
        .action-buttons { display:flex;gap:6px;flex-wrap:wrap; }
        .action-buttons form { margin:0; }
        .modal {
            display:none;position:fixed;inset:0;background:#0009;
            justify-content:center;align-items:center;padding:18px;z-index:9999;
        }
        .modal-content {
            background:white;width:900px;max-width:100%;max-height:90vh;
            overflow-y:auto;padding:25px;border-radius:12px;box-sizing:border-box;
        }
        .modal-content h2 { margin-top:0; }
        .form-group { margin-bottom:17px; }
        .form-group label { display:block;font-weight:bold;margin-bottom:7px; }
        .form-group input,.form-group select { width:100%;font-size:15px; }
        #purchaseOrderModal h2 { margin:0 0 18px; }
        .po-order-fields { display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:12px; }
        .product-section { background:#f8f9fa;border:1px solid var(--line,#ddd);border-radius:10px;padding:15px; }
        html[data-theme="dark"] .product-section { background:#132236; }
        .product-header { margin-bottom:12px; }
        .product-row { display:grid;grid-template-columns:minmax(0,2.5fr) minmax(80px,.65fr) minmax(120px,1fr) auto;gap:12px;align-items:end; }
        .product-row + .product-row { margin-top:12px;padding-top:12px;border-top:1px solid var(--line,#ddd); }
        .product-row .form-group { min-width:0;margin-bottom:0; }
        .po-order-fields input,.po-order-fields select,.product-row input { min-width:0;height:44px; }
        .product-search-field { position:relative; }
        .product-search-field i { position:absolute;inset-inline-start:12px;top:50%;transform:translateY(-50%);color:var(--muted,#52667c);pointer-events:none; }
        .product-search-field input { padding-inline-start:35px; }
        .remove-product-btn { width:44px;height:44px;padding:0; }
        .modal-actions { display:flex;justify-content:flex-end;gap:10px;margin-top:25px; }
        .alert-success,.alert-error { padding:12px 15px;border-radius:7px;margin-bottom:20px; }
        .alert-success { background:#d4edda;color:#155724; }
        .alert-error { background:#f8d7da;color:#721c24; }
        .alert-error ul { margin:0;padding-left:20px; }

        /* Purchase Order View Modal */
        .po-view-modal { z-index:11000; }
        .po-view-content { width:1000px; }
        .po-view-header { margin-bottom:20px; }
        .po-view-header h2 { margin:0; }
        .po-view-close { border:0;background:transparent;font-size:28px;cursor:pointer; }
        .po-view-details { display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:20px 0; }
        .po-view-detail { background:#f5f7fa;padding:14px;border-radius:8px;overflow-wrap:anywhere; }
        .po-view-detail small { display:block;color:#666;margin-bottom:6px; }
        .po-view-table { margin-top:12px; }
        .po-view-footer { display:flex;justify-content:flex-end;margin-top:20px; }
        #poViewLoading { padding:20px 0; }
        @media(max-width:900px) {
            .stats-container { grid-template-columns:repeat(2,1fr); }
        }
        @media(max-width:600px) {
            .search-container form,.search-po { width:100%; }
            .po-filter-number { flex-basis:100%; }
            .po-view-details { grid-template-columns:1fr; }
            .modal-content { padding:16px; }
            .po-order-fields { grid-template-columns:minmax(0,1fr);gap:0; }
            .product-row { grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr) auto; }
            .product-picker { grid-column:1/-1; }
            #purchaseOrderModal .modal-actions { flex-wrap:wrap; }
        }
    </style>
</head>

<body class="admin-workspace dashboard-theme">
@include('partials.workspace.sidebar')

<div class="main admin-page">
    <x-admin-page-header title="Purchase Orders" subtitle="Create and manage purchase orders." />

    @if(session('success'))
        <div class="alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert-error">{{ session('error') }}</div>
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

    <div class="ui-metrics">
        <x-metric label="Pending Orders" :value="$pendingCount" tone="warning" icon="fa-clock" />
        <x-metric label="Ordered" :value="$orderedCount" tone="info" icon="fa-truck" />
        <x-metric label="Received" :value="$receivedCount" tone="success" icon="fa-circle-check" />
        <x-metric label="Total" :value="$totalCount" tone="info" icon="fa-boxes-stacked" />
    </div>

    <div class="search-container admin-page-toolbar">
        <form method="GET" action="{{ route('purchase.order') }}">
            <div class="po-filter-field po-filter-number">
                <label for="poSearch">PO Number</label>
                <input type="text" id="poSearch" name="search" class="search-po" value="{{ request('search') }}">
            </div>
            <div class="po-filter-field">
                <label for="poDateFrom">Order Date From</label>
                <input type="date" id="poDateFrom" name="date_from" value="{{ request('date_from') }}">
            </div>
            <div class="po-filter-field">
                <label for="poDateTo">Order Date To</label>
                <input type="date" id="poDateTo" name="date_to" value="{{ request('date_to') }}">
            </div>
            <div class="po-filter-actions">
                <button type="submit" class="search-btn">
                    <i class="fa-solid fa-search" aria-hidden="true"></i> Search
                </button>
                <button type="button" class="admin-page-action" data-open-purchase-order>
                    <i class="fa-solid fa-plus" aria-hidden="true"></i> New Purchase Order
                </button>
            </div>
        </form>
    </div>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>PO No.</th>
                    <th>Supplier</th>
                    <th>Total Amount</th>
                    <th>Status</th>
                    <th>Order Date</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($purchaseOrders as $purchaseOrder)
                    <tr>
                        <td><strong>{{ $purchaseOrder->po_number }}</strong></td>
                        <td>{{ $purchaseOrder->supplier }}</td>
                        <td>₱{{ number_format((float)$purchaseOrder->total_amount, 2) }}</td>
                        <td>
                            @php
                                $statusClass = match($purchaseOrder->status) {
                                    'Pending' => 'status-pending',
                                    'Ordered' => 'status-ordered',
                                    'Partially Received' => 'status-partial',
                                    'Received' => 'status-received',
                                    'Cancelled' => 'status-cancelled',
                                    default => ''
                                };
                            @endphp
                            <span class="status {{ $statusClass }}">
                                {{ $purchaseOrder->status }}
                            </span>
                        </td>
                        <td>
                            {{ $purchaseOrder->order_date
                                ? \Carbon\Carbon::parse($purchaseOrder->order_date)->format('M d, Y')
                                : 'N/A' }}
                        </td>
                        <td>
                            <div class="action-buttons">
                                <button type="button" class="view-btn"
                                        data-view-purchase-order="{{ $purchaseOrder->id }}">
                                    <i class="fa-solid fa-eye"></i> View
                                </button>

                                @if($purchaseOrder->status === 'Pending')
                                    <form action="{{ route('purchase.order.ordered', $purchaseOrder->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="ordered-btn"
                                                data-confirm-purchase-order="Mark this purchase order as Ordered?">
                                            <i class="fa-solid fa-check"></i> Order
                                        </button>
                                    </form>
                                @endif

                                @if(!in_array($purchaseOrder->status, ['Received', 'Cancelled']))
                                    <form action="{{ route('purchase.order.cancel', $purchaseOrder->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="cancel-btn-small"
                                                data-confirm-purchase-order="Cancel this purchase order?">
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;padding:30px;">No purchase orders found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('partials.table-pagination', ['paginator' => $purchaseOrders])
</div>

<!-- New Purchase Order Modal -->
<div id="purchaseOrderModal" class="modal">
    <div class="modal-content">
        <h2>New Purchase Order</h2>
        <form action="{{ route('purchase.order.store') }}" method="POST">
            @csrf

            <div class="po-order-fields">
                <div class="form-group">
                    <label for="supplier">Supplier</label>
                    <select name="supplier" id="supplier" required>
                        <option value="">Select supplier</option>
                        @forelse($suppliers as $supplier)
                            <option value="{{ $supplier->name }}">{{ $supplier->name }}</option>
                        @empty
                            <option value="" disabled>No active suppliers available</option>
                        @endforelse
                    </select>
                </div>

                <div class="form-group">
                    <label for="order_date">Order Date</label>
                    <input type="date" name="order_date" id="order_date"
                           value="{{ date('Y-m-d') }}" required>
                </div>
            </div>

            <div class="product-section">
                <div class="product-header">
                    <h3>Products</h3>
                    <button type="button" class="add-product-btn" data-add-purchase-order-product>
                        <i class="fa-solid fa-plus"></i> Add Product
                    </button>
                </div>
                <div id="productRows"></div>
                <template id="purchaseOrderProductRow">
                    <div class="product-row">
                        <div class="form-group product-picker">
                            <label class="sr-only" data-product-label="search">Product</label>
                            <div class="product-search-field">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <input type="search" placeholder="Search products" autocomplete="off" required>
                                <input type="hidden" data-product-field="product_id">
                            </div>
                        </div>
                        <div class="form-group">
                            <label data-product-label="quantity">Quantity</label>
                            <input type="number" data-product-field="quantity" min="1" required>
                        </div>
                        <div class="form-group">
                            <label data-product-label="unit_price">Supplier price</label>
                            <input type="number" data-product-field="unit_price" min="0" step="0.01" required>
                        </div>
                        <button type="button" class="remove-product-btn" aria-label="Remove product" title="Remove product">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>
                </template>
            </div>

            <div class="modal-actions">
                <button type="button" class="cancel-modal-btn" data-close-purchase-order>Cancel</button>
                <button type="submit" class="save-btn">
                    <i class="fa-solid fa-check"></i> Create Purchase Order
                </button>
            </div>
        </form>
    </div>
</div>

<!-- View Purchase Order Modal -->
<div id="purchaseOrderViewModal" class="modal po-view-modal">
    <div class="modal-content po-view-content">
        <div class="po-view-header">
            <h2><i class="fa-solid fa-file-invoice"></i> Purchase Order Details</h2>
            <button type="button" class="po-view-close" data-close-purchase-order-view>&times;</button>
        </div>

        <p id="poViewLoading">Loading purchase order...</p>
        <div id="poViewError" class="alert-error" style="display:none;"></div>

        <div id="poViewDetails" style="display:none;">
            <div class="po-view-details">
                <div class="po-view-detail"><small>PO Number</small><strong id="poViewNumber"></strong></div>
                <div class="po-view-detail"><small>Supplier</small><strong id="poViewSupplier"></strong></div>
                <div class="po-view-detail"><small>Status</small><strong id="poViewStatus"></strong></div>
                <div class="po-view-detail"><small>Order Date</small><strong id="poViewDate"></strong></div>
                <div class="po-view-detail"><small>Total Amount</small><strong id="poViewTotal"></strong></div>
            </div>

            <h3>Products in this Order</h3>
            <div style="overflow-x:auto;">
                <table class="po-view-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Ordered</th>
                            <th>Received</th>
                            <th>Remaining</th>
                            <th>Unit Price</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>
                    <tbody id="poViewItems"></tbody>
                </table>
            </div>
        </div>

        <div class="po-view-footer">
            <button type="button" class="cancel-modal-btn" data-close-purchase-order-view>Close</button>
        </div>
    </div>
</div>

@include('partials.product-search')
<script nonce="{{ Vite::cspNonce() }}">
function openPurchaseOrderModal() {
    document.getElementById('purchaseOrderModal').style.display = 'flex';
}

function closePurchaseOrderModal() {
    document.getElementById('purchaseOrderModal').style.display = 'none';
}

let productIndex = 0;
const purchaseOrderProducts = @js($products->map(fn ($product) => [
    'id' => (string) $product->id,
    'name' => $product->name,
    'category' => implode(' · ', array_filter([$product->brand, $product->category])),
])->values());

function addProductRow(selectedId = '') {
    const rows = document.getElementById('productRows');
    const row = document.getElementById('purchaseOrderProductRow').content.firstElementChild.cloneNode(true);
    const search = row.querySelector('input[type="search"]');
    const productId = row.querySelector('[data-product-field="product_id"]');
    const fieldId = field => `po-product-${productIndex}-${field}`;
    search.id = fieldId('search');
    row.querySelectorAll('[data-product-field]').forEach(field => {
        const key = field.dataset.productField;
        field.name = `products[${productIndex}][${key}]`;
        field.id = fieldId(key);
    });
    row.querySelectorAll('[data-product-label]').forEach(label => {
        label.htmlFor = fieldId(label.dataset.productLabel);
    });
    productIndex++;
    rows.appendChild(row);

    function selectProduct(id) {
        const product = purchaseOrderProducts.find(item => item.id === String(id));
        productId.value = product?.id ?? '';
        search.value = product ? [product.name, product.category].filter(Boolean).join(' · ') : '';
        search.setCustomValidity('');
    }

    selectProduct(selectedId);
    search.addEventListener('input', () => {
        productId.value = '';
        search.setCustomValidity(search.value ? 'Choose a product from the search results.' : '');
    });
    const detachSuggestions = attachProductSuggestions(search, {
        container: row.closest('.modal'),
        find(query) {
            const terms = ProductSearch.terms(query);
            return purchaseOrderProducts.filter(product => ProductSearch.matches(terms, product.name, product.category));
        },
        onChoose: selectProduct,
    });
    row.querySelector('.remove-product-btn').addEventListener('click', () => {
        if (rows.childElementCount <= 1) {
            alert('At least one product is required.');
            return;
        }
        detachSuggestions();
        row.remove();
    });
    return search;
}

const reorderProductId = @js($products->firstWhere('id', request()->integer('product_id'))?->id);
document.addEventListener('DOMContentLoaded', () => {
    addProductRow(reorderProductId ?? '');
    if (reorderProductId !== null) openPurchaseOrderModal();
});

async function openPurchaseOrderView(id) {
    const modal = document.getElementById('purchaseOrderViewModal');
    const loading = document.getElementById('poViewLoading');
    const details = document.getElementById('poViewDetails');
    const errorBox = document.getElementById('poViewError');
    const itemsBody = document.getElementById('poViewItems');

    modal.style.display = 'flex';
    loading.style.display = 'block';
    loading.textContent = 'Loading purchase order...';
    details.style.display = 'none';
    errorBox.style.display = 'none';
    itemsBody.replaceChildren();

    try {
        const response = await fetch(
            @json(url('/purchase-orders')) + '/' + encodeURIComponent(id) + '/details',
            {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }
        );

        if (!response.ok) {
            throw new Error('Request failed: ' + response.status);
        }

        const po = await response.json();

        document.getElementById('poViewNumber').textContent = po.po_number ?? 'N/A';
        document.getElementById('poViewSupplier').textContent = po.supplier ?? 'N/A';
        document.getElementById('poViewStatus').textContent = po.status ?? 'N/A';
        document.getElementById('poViewDate').textContent = po.order_date ?? 'N/A';
        document.getElementById('poViewTotal').textContent = formatPeso(po.total_amount);

        if (!Array.isArray(po.items) || po.items.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 6;
            cell.textContent = 'No products found for this purchase order.';
            row.appendChild(cell);
            itemsBody.appendChild(row);
        } else {
            po.items.forEach(item => {
                const row = document.createElement('tr');
                [
                    item.product ?? 'Unknown Product',
                    item.ordered ?? 0,
                    item.received ?? 0,
                    item.remaining ?? 0,
                    formatPeso(item.unit_price),
                    formatPeso(item.subtotal)
                ].forEach(value => {
                    const cell = document.createElement('td');
                    cell.textContent = String(value);
                    row.appendChild(cell);
                });
                itemsBody.appendChild(row);
            });
        }

        loading.style.display = 'none';
        details.style.display = 'block';
    } catch (error) {
        console.error('Purchase Order View error:', error);
        loading.style.display = 'none';
        errorBox.textContent =
            'Hindi ma-load ang purchase order. Tiyaking naidagdag ang /purchase-orders/{id}/details route at details() controller method.';
        errorBox.style.display = 'block';
    }
}

function formatPeso(value) {
    return '₱' + Number(value ?? 0).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function closePurchaseOrderView() {
    document.getElementById('purchaseOrderViewModal').style.display = 'none';
}

window.addEventListener('click', function(event) {
    if (event.target === document.getElementById('purchaseOrderModal')) {
        closePurchaseOrderModal();
    }
    if (event.target === document.getElementById('purchaseOrderViewModal')) {
        closePurchaseOrderView();
    }
});

document.querySelector('[data-open-purchase-order]')?.addEventListener('click', openPurchaseOrderModal);
document.querySelector('[data-close-purchase-order]').addEventListener('click', closePurchaseOrderModal);
document.querySelector('[data-add-purchase-order-product]').addEventListener('click', () => addProductRow().focus());
document.querySelectorAll('[data-view-purchase-order]').forEach(button => {
    button.addEventListener('click', () => openPurchaseOrderView(button.dataset.viewPurchaseOrder));
});
document.querySelectorAll('[data-close-purchase-order-view]').forEach(button => button.addEventListener('click', closePurchaseOrderView));
document.querySelectorAll('[data-confirm-purchase-order]').forEach(button => {
    button.addEventListener('click', event => {
        if (!confirm(button.dataset.confirmPurchaseOrder)) event.preventDefault();
    });
});
</script>
</body>
</html>
