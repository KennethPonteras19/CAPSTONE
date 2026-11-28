<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory | TMTA POS</title>
    <link rel="stylesheet" href="{{ asset('css/sales.css') }}?v={{ filemtime(public_path('css/sales.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/inventory.css') }}?v={{ filemtime(public_path('css/inventory.css')) }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    @include('admin.partials.assets')
</head>
<body class="admin-workspace dashboard-theme">

@include('partials.workspace.sidebar')
<!-- MAIN -->
<div class="main admin-page">
    <x-admin-page-header title="Inventory" subtitle="Check product stock and availability." />

    <form class="admin-page-search" method="GET" role="search">
        <input type="search" name="search" value="{{ request('search') }}" placeholder="Search products" aria-label="Search products"
               autocomplete="off" maxlength="255" data-product-suggestions="{{ route('inventory.product-suggestions') }}" data-submit-suggestion>
    </form>

    <!-- TABLE -->
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Category</th>
                    <th>Stock</th>
                    <th>Status</th>
                    <th>Last Updated</th>
                </tr>
            </thead>

            <tbody>

@forelse($products as $product)

@php
    if ($product->isPricePending()) {
        $status = 'Price pending';
        $class = 'status-low';
    } elseif ($product->stock == 0) {
        $status = 'Out of Stock';
        $class = 'status-low';
    } elseif ($product->stock <= $product->reorder_threshold) {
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
    <td>{{ $product->stock }}</td>

    <td class="{{ $class }}">
        {{ $status }}
    </td>

    <td>{{ $product->updated_at->format('M d, Y') }}</td>
</tr>

@empty

<tr>
    <td colspan="5">No products found.</td>
</tr>

@endforelse

</tbody>
        </table>
    </div>

</div>

</body>
</html>
