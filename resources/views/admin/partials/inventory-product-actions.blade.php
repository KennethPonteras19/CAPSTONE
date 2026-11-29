<div class="inventory-product-actions">
    @moduleRoute('admin', 'purchase.order')
        <a class="inventory-reorder-btn" href="{{ route('purchase.order', ['product_id' => $product->id]) }}" aria-label="Reorder {{ $product->name }}">
            <i class="fa-solid fa-cart-plus" aria-hidden="true"></i> Reorder
        </a>
    @endmoduleRoute
    @moduleRoute('admin', 'inventory.products.archive')
        <form method="POST" action="{{ route('inventory.products.archive', $product->id) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="inventory-archive-btn" aria-label="Archive {{ $product->name }}">
                <i class="fa-solid fa-box-archive" aria-hidden="true"></i> Archive
            </button>
        </form>
    @endmoduleRoute
</div>
