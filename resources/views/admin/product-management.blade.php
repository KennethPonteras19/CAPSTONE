<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Management | TMTA POS</title>

    <link rel="stylesheet" href="{{ asset('css/productmanagement.css') }}?v={{ filemtime(public_path('css/productmanagement.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/table-pagination.css') }}">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @include('admin.partials.assets')
</head>

<body class="admin-workspace dashboard-theme">

<!-- ==================================================
     SIDEBAR
================================================== -->
@include('partials.workspace.sidebar')



<!-- ==================================================
     MAIN
================================================== -->
<div class="main admin-page">
    <x-admin-page-header title="Product Management" subtitle="Browse, add, and update products in the catalog." />

    @if(session('success'))
        <p class="notice success" role="status">{{ session('success') }}</p>
    @endif
    @error('delete')
        <p class="notice danger" role="alert">{{ $message }}</p>
    @enderror


    <div class="admin-page-toolbar">
        <div class="product-total"><span>Total Products</span><strong id="totalProducts">{{ $totalProducts }}</strong></div>
        <button type="button" class="admin-page-action" data-open-product-modal>
            <i class="fa-solid fa-plus" aria-hidden="true"></i> Add Product
        </button>
    </div>

    <section class="inventory-tools" aria-label="Inventory search and import">
        <form class="product-filters" method="GET" action="{{ route('product.management') }}" role="search" aria-label="Filter products">
            <label for="productSearch">Search
                <input type="search" name="search" id="productSearch" value="{{ request('search') }}"
                       autocomplete="off" maxlength="255" data-product-suggestions="{{ route('products.product-suggestions') }}" data-submit-suggestion
                       aria-controls="productTable" placeholder="Name, category or brand">
            </label>
            <label for="categoryFilter">Category
                <select name="category" id="categoryFilter" aria-controls="productTable">
                    <option value="">All categories</option>
                    @foreach($filterCategories as $filterCategory)
                        <option value="{{ $filterCategory }}" @selected(request('category') === $filterCategory)>{{ $filterCategory }}</option>
                    @endforeach
                </select>
            </label>
            <label for="brandFilter">Brand
                <select name="brand" id="brandFilter" aria-controls="productTable">
                    <option value="">All brands</option>
                    @foreach($filterBrands as $filterBrand)
                        <option value="{{ $filterBrand }}" @selected(request('brand') === $filterBrand)>{{ $filterBrand }}</option>
                    @endforeach
                </select>
            </label>
            <label for="statusFilter">Status
                <select name="status" id="statusFilter" aria-controls="productTable">
                    <option value="">All statuses</option>
                    @foreach(['Available', 'Low Stock', 'Out of Stock', 'Price pending'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label for="addedFilter">Date added
                <select name="added" id="addedFilter" aria-controls="productTable">
                    <option value="">Any time</option>
                    <option value="recent" @selected(request('added') === 'recent')>Recently added</option>
                </select>
            </label>
            <div class="product-filter-actions">
                <button type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>
                <a href="{{ route('product.management') }}">Clear</a>
            </div>
        </form>
        @moduleRoute('admin', 'products.import')
        <form method="POST" action="{{ route('products.import') }}" enctype="multipart/form-data" class="product-import-form">
            @csrf
            <div class="product-import-heading">
                <span class="product-import-icon" aria-hidden="true"><i class="fa-solid fa-file-excel"></i></span>
                <span><strong>Import products</strong><small>Add products from a CSV or Excel file.</small></span>
            </div>
            <div class="product-import-file">
                <label for="productImport">Choose a CSV or Excel file</label>
                <input type="file" name="file" id="productImport" accept=".csv,.xlsx,.xls" required
                       aria-describedby="productImportHelp @error('file', 'productImport') productImportError @enderror"
                       @error('file', 'productImport') aria-invalid="true" @enderror>
            </div>
            <button class="product-import-submit" type="submit"><i class="fa-solid fa-upload" aria-hidden="true"></i> Import file</button>
            <p class="product-import-help" id="productImportHelp">Use the first sheet for Excel files. Required columns are name, category, stock, stock_unit, and price. Optional columns are brand, reorder_threshold, category_group, and size.</p>
            @error('file', 'productImport')
                <p class="notice danger product-import-error" id="productImportError" role="alert">{{ $message }}</p>
            @enderror
        </form>
        @endmoduleRoute
    </section>
    <p id="productResultsCount" class="product-results-count" role="status" aria-live="polite">
        Showing {{ $products->count() }} of {{ $products->total() }} matching products
        @if(request('added') === 'recent') · Added in the last 7 days @endif
    </p>


    <!-- ==================================================
         PRODUCT TABLE
    ================================================== -->
    <div class="table-container">

        <table id="productTable">

            <thead>

                <tr>

                    @foreach(['Name', 'Category', 'Brand', 'Stock', 'Price', 'Status'] as $column)
                        <th scope="col" aria-sort="none">
                            <button type="button" class="product-sort" data-column="{{ $loop->index }}"
                                    data-type="{{ in_array($column, ['Stock', 'Price']) ? 'number' : 'text' }}"
                                    title="Sort {{ $column }} ascending">
                                {{ $column }}
                                <span class="sort-arrows" aria-hidden="true"><span class="sort-up">▲</span><span class="sort-down">▼</span></span>
                            </button>
                        </th>
                    @endforeach

                    <th scope="col">
                        Action
                    </th>

                </tr>

            </thead>



            <tbody>

                @forelse($products as $product)

                    <tr data-product-row>

                        <!-- NAME -->
                        <td>
                            <x-product-thumbnail :src="$product->image_url" />
                            {{ $product->name }}
                        </td>



                        <!-- CATEGORY -->
                        <td>
                            @if($product->category_group){{ $product->category_group }} › @endif{{ $product->category }}
                        </td>



                        <!-- BRAND ADDED -->
                        <td>
                            {{ $product->brand ?: 'N/A' }}
                        </td>



                        <!-- STOCK -->
                        <td data-sort-value="{{ $product->stock }}">
                            {{ $product->boxStockLabel() ?? $product->stock.' '.($product->stock_unit ?? 'item') }}
                        </td>



                        <!-- PRICE -->
                        <td data-sort-value="{{ $product->price }}">

                            ₱{{ number_format($product->price, 2) }}
                            @if($product->units_per_box) / {{ $product->stock_unit }} @endif

                        </td>



                        <!-- STATUS -->
                        <td>

                            @if($product->trashed())
                                <span class="warning">Archived</span>
                            @elseif($product->isPricePending())
                                <span class="warning">Price pending</span>
                            @elseif($product->stock == 0)

                                <span class="danger">
                                    Out of Stock
                                </span>

                            @elseif($product->stock <= $product->reorder_threshold)

                                <span class="warning">
                                    Low Stock
                                </span>

                            @else

                                <span class="success">
                                    Available
                                </span>

                            @endif

                        </td>



                        <!-- ACTION -->
                        <td class="product-action-cell">
                            <div class="product-actions">
                                <button
                                    type="button"
                                    class="edit-btn"
                                    data-product="{{ json_encode($product->only(['id', 'name', 'category', 'category_group', 'size', 'brand', 'stock', 'reorder_threshold', 'stock_unit', 'units_per_box', 'price', 'image_url']) + ['stock_boxes' => $product->boxesInStock(), 'base_name' => \App\Support\ProductClassification::baseName($product->name, $product->size)]) }}">
                                    Edit
                                </button>
                                @if($product->trashed())
                                    @moduleRoute('admin', 'inventory.products.restore')
                                        <form action="{{ route('inventory.products.restore', $product->id) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="edit-btn" aria-label="Restore {{ $product->name }}">Restore</button>
                                        </form>
                                    @endmoduleRoute
                                @else
                                    <form action="{{ route('products.delete', $product->id) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="delete-btn" data-delete-product>
                                            Delete
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>

                    </tr>

                @empty
                    <tr><td colspan="7" class="product-empty-state">No products match these filters.</td></tr>
                @endforelse

            </tbody>

        </table>

    </div>
    @include('partials.table-pagination', ['paginator' => $products])
    @if(request()->filled('product_id'))
        <a class="ui-back" href="{{ route('product.management').'#productTable' }}">Show all products</a>
    @endif

</div>



<!-- ==================================================
     PRODUCT MODAL
================================================== -->
<div class="modal"
     id="productModal">

    <div class="modal-content">



        <h3 id="modalTitle">
            Add Product
        </h3>



        <form
            id="productForm"
            action="{{ route('products.store') }}"
            method="POST"
            enctype="multipart/form-data">

            @csrf

            @if($errors->any())
                <div class="notice danger" role="alert">
                    <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <div class="group product-image-editor" id="productImageGroup">
                <label for="product_image">Product Image</label>
                <img id="productImagePreview" class="product-image-preview" alt="Product image preview" hidden>
                <input type="file" name="image" id="product_image" accept="image/jpeg,image/png,image/webp" data-max-size="{{ \App\Models\Product::MAX_IMAGE_SIZE_KB * 1024 }}" hidden>
                <button type="button" class="image-upload-btn" id="insertProductImage">Insert Image</button>
                <p id="productImageHelp">JPG, PNG or WebP, up to {{ \App\Models\Product::MAX_IMAGE_SIZE_KB / 1024 }} MB. Leave empty to keep the current image.</p>
                <p id="productImageError" class="notice danger" role="alert" hidden></p>
            </div>


            <!-- PRODUCT ID -->
            <input
                type="hidden"
                name="id"
                id="product_id">



            <!-- ==================================================
                 NAME + CATEGORY
            ================================================== -->
            <div class="row">



                <div class="group">

                    <label id="productNameLabel" for="name">
                        Product Name
                    </label>

                    <input
                        type="text"
                        name="name"
                        id="name"
                        required>

                </div>



                <div class="group">

                    <label for="category">
                        Category
                    </label>

                    <select
                        name="category"
                        id="category"
                        required>

                        <option value="">
                            Select Category
                        </option>

                        @module('admin', 'inventory')
                            <option value="Consumables">Consumables</option>
                        @endmodule

                        @foreach(array_keys($categoryGroups) as $group)
                            <option value="{{ $group }}" data-category-group>{{ $group }}</option>
                        @endforeach
                        @foreach($standaloneCategories as $productCategory)
                            <option value="{{ $productCategory }}">{{ $productCategory }}</option>
                        @endforeach
                        <option value="__new_product_category__" data-new-category>New category…</option>
                    </select>
                    <input type="text" id="newProductCategory" name="category" aria-label="New category name" placeholder="Enter category name" maxlength="255" hidden disabled>
                </div>

            </div>

            <div class="row" id="productClassification" hidden>
                <div class="group" id="subcategoryGroup" hidden>
                    <label for="product_subcategory">Subcategory</label>
                    <select name="category" id="product_subcategory" disabled></select>
                </div>
                <div class="group" id="productSizeGroup" hidden>
                    <label for="product_size" id="productSizeLabel">Size</label>
                    <input type="text" name="size" id="product_size" maxlength="80" disabled>
                </div>
            </div>


            <!-- ==================================================
                 BRAND
            ================================================== -->
            <div class="row" id="brandRow">

                <div class="group">

                    <label>
                        Brand
                    </label>

                    <input
                        type="text"
                        name="brand"
                        id="brand"
                        placeholder="Enter brand">

                </div>

            </div>



            <!-- ==================================================
                 STOCK
            ================================================== -->
            <div class="row">



                <div class="group">

                    <label for="stock" id="stockQuantityLabel">
                        Stock Quantity
                    </label>

                    <input
                        type="number"
                        name="stock"
                        id="stock"
                        min="0"
                        step="0.01"
                        placeholder="Example: 10"
                        aria-describedby="boxedStockHelp"
                        required>
                    <input type="hidden" name="original_stock_boxes" id="originalStockBoxes" disabled>
                    <small id="boxedStockHelp" hidden></small>

                </div>

                <div class="group" id="reorderThresholdGroup">
                    <label for="reorder_threshold" id="reorderThresholdLabel">Low stock alert at</label>
                    <input type="number" name="reorder_threshold" id="reorder_threshold" min="0" step="1" value="5" required>
                </div>

                <div class="group" id="minimumStockGroup" hidden>
                    <label for="minimum_stock" id="minimumStockLabel">Minimum Stock</label>
                    <input type="number" name="minimum_stock" id="minimum_stock" min="0" step="0.001" value="0" disabled>
                </div>

                <div class="group">

                    <label for="stock_unit" id="stockUnitLabel">
                        Stock Unit
                    </label>

                    <select
                        name="stock_unit"
                        id="stock_unit"
                        required>

                        <option value="item">
                            Per Item
                        </option>

                        <option value="piece">
                            Piece
                        </option>

                        <option value="kg">
                            Kilogram (kg)
                        </option>

                        <option value="g">
                            Gram (g)
                        </option>

                        <option value="m3">
                            Cubic Meter (m³)
                        </option>

                        <option value="m">
                            Meter (m)
                        </option>

                        <option value="yd">
                            Yard (yd)
                        </option>

                        <option value="ft" data-unit-symbol="ft" data-price-unit="foot (ft)">
                            Feet (ft)
                        </option>

                        <option value="ft3" data-unit-symbol="ft³" data-price-unit="cubic foot (ft³)">
                            Cubic Feet (ft³)
                        </option>

                        <option value="in">
                            Inch (in)
                        </option>

                        <option value="cm">
                            Centimeter (cm)
                        </option>

                        <option value="mm">
                            Millimeter (mm)
                        </option>

                        <option value="L">
                            Liter (L)
                        </option>

                        <option value="box">
                            Box
                        </option>

                        <option value="pack">
                            Pack
                        </option>

                    </select>

                </div>

            </div>



            <!-- ==================================================
                 PRICE
            ================================================== -->
            <div class="row">

                <div class="group">

                    <label for="price" id="priceLabel">
                        Price
                    </label>

                    <input
                        type="number"
                        name="price"
                        id="price"
                        step="0.01"
                        min="0"
                        required>

                </div>

                <div class="group" id="truckLoadPriceGroup" hidden>
                    <label for="truck_load_price">Elf (Truckload) Price (optional)</label>
                    <input
                        type="number"
                        name="truck_load_price"
                        id="truck_load_price"
                        step="0.01"
                        min="0"
                        placeholder="Price for one Elf (Truckload)"
                        disabled>
                    <small>Customers can choose this price when a units-per-truck-load conversion is set.</small>
                </div>

            </div>

            <div class="row" id="truckLoadQuantityGroup" hidden>
                <div class="group">
                    <label for="truck_load_quantity" id="truckLoadQuantityLabel">Units per Elf (Truckload)</label>
                    <input
                        type="number"
                        name="truck_load_quantity"
                        id="truck_load_quantity"
                        step="0.001"
                        min="0.001"
                        max="1000000"
                        placeholder="Example: 100"
                        disabled>
                    <small id="truckLoadQuantityHelp">Set how many units of the selected measure fit in one Elf (Truckload).</small>
                </div>
            </div>

            <div class="unit-price-preview" id="unitPricePreview" hidden>
                <div>
                    <strong>Price calculation preview</strong>
                    <small>Sale amount = quantity × price per unit</small>
                </div>
                <label for="pricePreviewQuantity">
                    Test quantity
                    <input type="number" id="pricePreviewQuantity" min="0" step="0.001" value="1">
                </label>
                <p id="pricePreviewResult" role="status" aria-live="polite"></p>
            </div>



            <!-- ==================================================
                 MODAL BUTTONS
            ================================================== -->
            <div class="modal-actions">

                <button
                    type="button"
                    data-close-product-modal>

                    Cancel

                </button>



                <button
                    type="submit"
                    class="save-btn">

                    <span id="saveProductText">Save Product</span>

                </button>

            </div>



        </form>

    </div>

</div>



<!-- ==================================================
     JAVASCRIPT
================================================== -->
<script nonce="{{ Vite::cspNonce() }}">

const productTable = document.getElementById('productTable');
const productSortButtons = productTable.querySelectorAll('.product-sort');
const productCollator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});

productSortButtons.forEach(button => {
    button.addEventListener('click', () => {
        const header = button.closest('th');
        const direction = header.getAttribute('aria-sort') === 'ascending' ? 'descending' : 'ascending';
        const column = Number(button.dataset.column);
        const body = productTable.tBodies[0];
        const rows = Array.from(body.querySelectorAll('[data-product-row]'));

        rows.sort((left, right) => {
            const leftCell = left.cells[column];
            const rightCell = right.cells[column];
            const comparison = button.dataset.type === 'number'
                ? Number(leftCell.dataset.sortValue) - Number(rightCell.dataset.sortValue)
                : productCollator.compare(leftCell.textContent.trim(), rightCell.textContent.trim());
            return direction === 'ascending' ? comparison : -comparison;
        });
        rows.forEach(row => body.appendChild(row));

        productSortButtons.forEach(sortButton => {
            sortButton.closest('th').setAttribute('aria-sort', 'none');
            sortButton.title = `Sort ${sortButton.textContent.trim().split(/\s/)[0]} ascending`;
        });
        header.setAttribute('aria-sort', direction);
        button.title = `Sort ${button.textContent.trim().split(/\s/)[0]} ${direction === 'ascending' ? 'descending' : 'ascending'}`;
    });
});

let previewUrl = null;
const imageInput = document.getElementById('product_image');
const imagePreview = document.getElementById('productImagePreview');
const imageError = document.getElementById('productImageError');
const productForm = document.getElementById('productForm');
const consumablePriceFormatter = new Intl.NumberFormat('en-PH', {
    style: 'currency',
    currency: 'PHP'
});

function validateProductImage() {
    const file = imageInput.files[0];
    const maxSize = Number(imageInput.dataset.maxSize);
    const tooLarge = file && file.size > maxSize;
    imageError.hidden = !tooLarge;
    imageError.textContent = tooLarge ? `Choose an image up to ${maxSize / 1024 / 1024} MB.` : '';
    return !tooLarge;
}

productForm.addEventListener('submit', event => {
    if (!validateProductImage()) event.preventDefault();
});
productForm.addEventListener('reset', () => {
    imageError.hidden = true;
    imageError.textContent = '';
});

function setProductImagePreview(url) {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = null;
    imagePreview.hidden = !url;
    if (url) imagePreview.src = url;
    else imagePreview.removeAttribute('src');
}

document.getElementById('insertProductImage').addEventListener('click', () => imageInput.click());
imageInput.addEventListener('change', () => {
    if (!validateProductImage()) {
        setProductImagePreview(null);
        return;
    }
    const file = imageInput.files[0];
    if (!file) return;
    const url = URL.createObjectURL(file);
    setProductImagePreview(url);
    previewUrl = url;
});

document.querySelectorAll('.edit-btn[data-product]').forEach(button => {
    button.addEventListener('click', () => editProduct(JSON.parse(button.dataset.product)));
});

function openModal()
{
    const modal =
        document.getElementById("productModal");

    const form =
        document.getElementById("productForm");

    const title =
        document.getElementById("modalTitle");



    form.reset();
    document.querySelector('#category option[data-edit-category]')?.remove();
    setProductImagePreview(null);

    document.getElementById("product_id").value = "";
    document.getElementById("brand").value = "";
    productForm.dataset.mode = 'add';
    setInventoryEntryType(false);
    setProductClassification();
    document.getElementById("stock_unit").value = "item";
    document.getElementById("reorder_threshold").value = "5";
    setBoxedStockFields();

    title.innerText = "Add Product";

    modal.style.display = "flex";
}



function closeModal()
{
    document.getElementById("productModal").style.display = "none";
}



function editProduct(product)
{
    const {id = '', name = '', base_name: baseName = name, category = '', category_group: categoryGroup, size = '', brand, stock = '', reorder_threshold: reorderThreshold = 5, stock_unit: stockUnit, price = '', image_url: imageUrl} = product;
    document.getElementById('productForm').reset();
    document.querySelector('#category option[data-edit-category]')?.remove();
    setProductImagePreview(imageUrl);
    productForm.dataset.mode = id ? 'edit' : 'add';
    setInventoryEntryType(false);
    const categorySelect = document.getElementById('category');
    const groupOption = [...categorySelect.options].find(option => option.hasAttribute('data-category-group') && option.value === categoryGroup);
    let categoryOption = groupOption ?? [...categorySelect.options].find(option => !option.hasAttribute('data-category-group') && option.value === category);
    if (!categoryOption && category) {
        const label = Object.hasOwn(productCategoryGroups, category) ? `${category} (existing category)` : category;
        categoryOption = new Option(label, category);
        categoryOption.setAttribute('data-edit-category', '');
        categorySelect.add(categoryOption);
    }
    categorySelect.selectedIndex = categoryOption?.index ?? 0;
    setProductClassification(groupOption ? category : '', size);
    const unitSelect = document.getElementById('stock_unit');
    if (stockUnit && ![...unitSelect.options].some(option => option.value === stockUnit)) {
        unitSelect.add(new Option(stockUnit, stockUnit));
    }
    const modal =
        document.getElementById("productModal");



    document.getElementById("modalTitle").innerText =
        id ? 'Edit Product' : 'Add Product';



    document.getElementById("product_id").value =
        id;



    document.getElementById("name").value =
        baseName;



    document.getElementById("brand").value =
        brand ?? '';



    document.getElementById("stock").value =
        stock;



    document.getElementById("stock_unit").value =
        stockUnit ?? 'item';

    document.getElementById("reorder_threshold").value = reorderThreshold;
    setBoxedStockFields(product.units_per_box, product.stock_boxes, product.original_stock_boxes ?? product.stock_boxes);



    document.getElementById("price").value =
        price;



    modal.style.display = "flex";
}

function setInventoryEntryType(isConsumable) {
    const form = document.getElementById('productForm');
    const stock = document.getElementById('stock');
    const category = document.getElementById('category');
    const stockUnit = document.getElementById('stock_unit');
    const threshold = document.getElementById('reorder_threshold');
    const minimumStock = document.getElementById('minimum_stock');
    const productId = document.getElementById('product_id');
    const truckLoadPrice = document.getElementById('truck_load_price');
    const truckLoadQuantity = document.getElementById('truck_load_quantity');

    form.action = isConsumable
        ? @json(route('consumables.store'))
        : @json(route('products.store'));
    form.dataset.entryType = isConsumable ? 'consumable' : 'product';

    document.getElementById('productImageGroup').hidden = isConsumable;
    document.getElementById('brandRow').hidden = isConsumable;
    document.getElementById('reorderThresholdGroup').hidden = isConsumable;
    document.getElementById('minimumStockGroup').hidden = !isConsumable;
    document.getElementById('truckLoadPriceGroup').hidden = !isConsumable;
    document.getElementById('truckLoadQuantityGroup').hidden = !isConsumable;
    document.getElementById('unitPricePreview').hidden = !isConsumable;
    threshold.disabled = isConsumable;
    threshold.required = !isConsumable;
    minimumStock.disabled = !isConsumable;
    minimumStock.required = false;
    stock.required = !isConsumable;
    truckLoadPrice.disabled = !isConsumable;
    truckLoadQuantity.disabled = !isConsumable;
    stockUnit.name = isConsumable ? 'unit' : 'stock_unit';
    productId.disabled = isConsumable;

    if (isConsumable) {
        imageInput.value = '';
        setProductImagePreview(null);
        if (stockUnit.value === 'item') stockUnit.value = 'piece';
        stock.name = 'stock';
        stock.step = '0.001';
        document.getElementById('productNameLabel').textContent = 'Consumable Name';
        document.getElementById('stockQuantityLabel').textContent = 'Current Stock';
        document.getElementById('stockUnitLabel').textContent = 'Unit of Measure';
        document.getElementById('saveProductText').textContent = 'Add Consumable';
        document.getElementById('modalTitle').textContent = 'Add Consumable';
    } else {
        document.getElementById('productNameLabel').textContent = 'Product Name';
        document.getElementById('saveProductText').textContent = 'Save Product';
        document.getElementById('modalTitle').textContent = 'Add Product';
        setBoxedStockFields();
    }

    updateUnitLabels();
    updatePricePreview();
}

function updateUnitLabels() {
    const unit = document.getElementById('stock_unit');
    const selectedOption = unit.options[unit.selectedIndex];
    const symbol = selectedOption.dataset.unitSymbol || unit.value;
    const priceUnit = selectedOption.dataset.priceUnit || selectedOption.text.trim().toLowerCase();
    const isConsumable = productForm.dataset.entryType === 'consumable';

    if (isConsumable) {
        document.getElementById('stockQuantityLabel').textContent = `Current Stock (${symbol}, optional — blank for visual checks)`;
        document.getElementById('minimumStockLabel').textContent = `Minimum Stock (${symbol})`;
        document.getElementById('priceLabel').textContent = `Price per ${priceUnit}`;
        document.getElementById('truckLoadQuantityLabel').textContent = `Units per Elf (Truckload) (${symbol})`;
        document.getElementById('truckLoadQuantityHelp').textContent =
            `Enter how many ${priceUnit} fit in one Elf (Truckload). Required when an Elf (Truckload) price is set.`;
    }
    updatePricePreview();
}

function updatePricePreview() {
    const preview = document.getElementById('pricePreviewResult');
    if (!preview) return;

    const quantity = Number(document.getElementById('pricePreviewQuantity').value) || 0;
    const unit = document.getElementById('stock_unit');
    const selectedOption = unit.options[unit.selectedIndex];
    const symbol = selectedOption.dataset.unitSymbol || unit.value;
    const price = Number(document.getElementById('price').value) || 0;

    preview.textContent = `${quantity} ${symbol} × ${consumablePriceFormatter.format(price)} = ${consumablePriceFormatter.format(quantity * price)}`;
}

function setCustomProductCategory(enabled) {
    const category = document.getElementById('category');
    const customCategory = document.getElementById('newProductCategory');
    category.name = enabled ? '' : 'category';
    category.required = !enabled;
    customCategory.hidden = !enabled;
    customCategory.disabled = !enabled;
    customCategory.required = enabled;
}

const productCategoryGroups = {{ \Illuminate\Support\Js::from($categoryGroups) }};

function setProductClassification(savedSubcategory = '', savedSize = '') {
    const category = document.getElementById('category');
    const option = category.selectedOptions[0];
    const inGroup = option?.hasAttribute('data-category-group') ?? false;
    const isCustom = option?.hasAttribute('data-new-category') ?? false;
    const subcategory = document.getElementById('product_subcategory');
    setCustomProductCategory(isCustom);

    if (inGroup) category.name = 'category_group';
    const options = inGroup ? Object.keys(productCategoryGroups[category.value]) : [];
    subcategory.replaceChildren(new Option('Select subcategory', ''), ...options.map(name => new Option(name, name)));
    subcategory.value = options.includes(savedSubcategory) ? savedSubcategory : '';
    subcategory.required = inGroup;
    subcategory.disabled = !inGroup;
    document.getElementById('subcategoryGroup').hidden = !inGroup;
    document.getElementById('product_size').value = savedSize ?? '';
    updateProductSize();
}

function updateProductSize() {
    const category = document.getElementById('category');
    const subcategory = document.getElementById('product_subcategory');
    const size = document.getElementById('product_size');
    const hasSubcategory = !subcategory.disabled && Boolean(subcategory.value);
    const example = hasSubcategory ? productCategoryGroups[category.value][subcategory.value] : null;
    const showSize = hasSubcategory || (subcategory.disabled && Boolean(size.value));
    document.getElementById('productClassification').hidden = subcategory.disabled && !showSize;
    document.getElementById('productSizeGroup').hidden = !showSize;
    document.getElementById('productSizeLabel').textContent = example ? 'Size (required)' : 'Size (optional)';
    size.placeholder = example ? `e.g. ${example}` : 'Enter size if applicable';
    size.required = Boolean(example);
    size.disabled = !showSize;
}

document.getElementById('category').addEventListener('change', event => {
    const isCustom = event.target.selectedOptions[0]?.hasAttribute('data-new-category') ?? false;
    setProductClassification();
    if (isCustom) document.getElementById('newProductCategory').focus();
    if (productForm.dataset.mode !== 'add') return;
    setInventoryEntryType(event.target.value === 'Consumables');
});
document.getElementById('product_subcategory').addEventListener('change', () => {
    document.getElementById('product_size').value = '';
    updateProductSize();
});
document.getElementById('stock_unit').addEventListener('input', updateUnitLabels);
document.getElementById('stock_unit').addEventListener('change', updateUnitLabels);
document.getElementById('price').addEventListener('input', updatePricePreview);
document.getElementById('pricePreviewQuantity').addEventListener('input', updatePricePreview);


function setBoxedStockFields(unitsPerBox, boxCount, originalBoxCount) {
    const stock = document.getElementById('stock');
    const unit = document.getElementById('stock_unit');
    const help = document.getElementById('boxedStockHelp');
    const original = document.getElementById('originalStockBoxes');
    const boxed = Number(unitsPerBox) > 0;
    const currentStock = stock.value;

    stock.name = boxed ? 'stock_boxes' : 'stock';
    stock.step = boxed ? '1' : '0.01';
    if (boxed) stock.value = boxCount ?? '';
    original.disabled = !boxed;
    original.value = originalBoxCount ?? '';
    document.getElementById('stockQuantityLabel').textContent = boxed ? 'Stock (boxes)' : 'Stock Quantity';
    document.getElementById('stockUnitLabel').textContent = boxed ? 'Selling Unit' : 'Stock Unit';
    document.getElementById('reorderThresholdLabel').textContent = boxed ? `Low stock alert at (${unit.value})` : 'Low stock alert at';
    if (productForm.dataset.entryType !== 'consumable') {
        document.getElementById('priceLabel').textContent = boxed ? `Price per ${unit.value}` : 'Price';
    }

    for (const option of unit.options) {
        option.disabled = boxed && option.value !== unit.value;
    }
    help.hidden = !boxed;
    help.textContent = boxed ? `Each box holds ${unitsPerBox} ${unit.value}. Current stock: ${currentStock} ${unit.value}.` : '';
}

window.onclick = function(event)
{
    const modal =
        document.getElementById("productModal");



    if (event.target === modal)
    {
        closeModal();
    }
};



@if($errors->any() && ! $errors->has('delete'))
@php
    $previousProduct = old();
    if ($editingProduct) {
        $previousProduct['image_url'] = $editingProduct->image_url;
        $previousProduct['units_per_box'] = $editingProduct->units_per_box;
        $currentBoxes = $editingProduct->boxesInStock();
        if ($currentBoxes !== null) {
            $previousProduct['stock'] = $editingProduct->stock;
            $previousProduct['stock_unit'] = $editingProduct->stock_unit;
            if ($errors->has('original_stock_boxes')) {
                $previousProduct['stock_boxes'] = $currentBoxes;
                $previousProduct['original_stock_boxes'] = $currentBoxes;
            }
            $previousProduct['stock_boxes'] ??= $currentBoxes;
            $previousProduct['original_stock_boxes'] ??= $currentBoxes;
        }
    }
@endphp
const previousProduct = {{ \Illuminate\Support\Js::from($previousProduct) }};
editProduct(previousProduct);
@endif
document.querySelector('[data-open-product-modal]')?.addEventListener('click', openModal);
document.querySelector('[data-close-product-modal]')?.addEventListener('click', closeModal);
document.querySelectorAll('[data-delete-product]').forEach(button => {
    button.addEventListener('click', event => {
        if (!confirm('Delete this product?')) event.preventDefault();
    });
});
</script>



</body>
</html>
