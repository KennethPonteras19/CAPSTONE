<div class="inventory-product-actions">
    @moduleRoute('admin', 'purchase.order')
        @if($product->stock <= ($product->reorder_threshold ?? 5))
            <a class="receive-btn" href="{{ route('purchase.order', ['product_id' => $product->id]) }}" title="Create a purchase order for {{ $product->name }}">Repurchase</a>
        @endif
    @endmoduleRoute
    @moduleRoute('admin', 'inventory.updateStock')
        <button type="button" class="receive-btn" onclick='openReceiveModal({{ $product->id }}, @json($product->name))'>
            <i class="fa-solid fa-box" aria-hidden="true"></i> Receive
        </button>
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
