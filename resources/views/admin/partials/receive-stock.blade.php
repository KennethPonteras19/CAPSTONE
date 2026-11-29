<dialog id="receiveModal" class="modal-box receive-modal" aria-labelledby="receiveStockTitle">
    <div class="modal-header">
        <h2 id="receiveStockTitle"><i class="fa-solid fa-box" aria-hidden="true"></i> Receive Stock</h2>
        <button type="button" class="close-btn" data-close-receive aria-label="Close Receive Stock">&times;</button>
    </div>

    <form action="{{ route('inventory.updateStock') }}" method="POST" id="receiveStockForm">
        @csrf
        <input type="hidden" name="purchase_order_id">
        <input type="hidden" name="product_id">

        <div class="receive-selectors">
            <div class="form-group">
                <label for="receiveSupplier">Supplier</label>
                <select id="receiveSupplier" required @disabled($receiveSuppliers->isEmpty()) autofocus>
                    <option value="">Select supplier</option>
                    @foreach($receiveSuppliers as $supplier => $orders)
                        <option value="{{ $loop->index }}">{{ $supplier }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="stockDestination">Receive into</label>
                <select name="destination" id="stockDestination">
                    <option value="store">Store</option>
                    <option value="warehouse">Warehouse</option>
                </select>
            </div>
        </div>

        <p class="receive-help-text" id="receiveProductHint" role="status">
            {{ $receiveSuppliers->isEmpty() ? 'There are no open purchase orders with stock to receive.' : 'Select a supplier to see its outstanding products.' }}
        </p>

        <div id="receiveSelection">
            <div class="receive-products">
                @foreach($receiveSuppliers as $orders)
                    <fieldset data-supplier-products="{{ $loop->index }}" hidden disabled>
                        <legend>Products to receive</legend>
                        <div class="receive-product-list">
                            @foreach($orders as $order)
                                @foreach($order->items as $item)
                                    @php($product = $item->product)
                                    @php($remaining = $item->quantity - $item->received_quantity)
                                    <div class="receive-product">
                                        <label class="receive-product-option">
                                            <input type="radio" name="purchase_order_item_id" value="{{ $item->id }}" required
                                                   data-order-id="{{ $order->id }}" data-product-id="{{ $product->id }}"
                                                   data-remaining="{{ $remaining }}" data-unit="{{ $product->stock_unit }}">
                                            <span>
                                                <strong>{{ $product->name }}</strong>
                                                <small>{{ $order->po_number }}</small>
                                                <span class="receive-product-values">
                                                    <span><small>Ordered quantity</small>{{ $item->quantity }} {{ $product->stock_unit }}</span>
                                                    <span><small>PO unit price</small>₱{{ number_format($item->unit_price, 2) }}</span>
                                                    <span><small>Remaining</small>{{ $remaining }} {{ $product->stock_unit }}</span>
                                                    <span><small>Store price</small>{{ $product->isPricePending() ? 'Pending' : '₱'.number_format($product->price, 2) }}</span>
                                                </span>
                                            </span>
                                        </label>
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>

            <fieldset id="receiveInputs" class="receive-inputs" hidden disabled>
                <legend>Receiving details</legend>
                <div class="form-group">
                    <label for="receiveQuantity">Quantity received</label>
                    <input type="number" name="quantity" id="receiveQuantity" min="1" step="1" required
                           aria-describedby="receiveQuantityHelp">
                    <small id="receiveQuantityHelp" class="receive-help-text"></small>
                </div>
                <div class="form-group" id="receiveStorePriceGroup">
                    <label for="receiveStorePrice">New store price (optional)</label>
                    <input type="number" name="store_price" id="receiveStorePrice"
                           min="0.01" max="99999999.99" step="0.01" aria-describedby="receiveStorePriceHelp">
                    <small id="receiveStorePriceHelp" class="receive-help-text">Leave blank to keep the current selling price per unit.</small>
                </div>
            </fieldset>
        </div>

        <div class="modal-actions">
            <button type="button" class="cancel-btn" data-close-receive>Cancel</button>
            <button type="submit" class="submit-btn" disabled>
                <i class="fa-solid fa-box" aria-hidden="true"></i> Receive Stock
            </button>
        </div>
    </form>
</dialog>
