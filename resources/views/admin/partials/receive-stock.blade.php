@php($retryReceive = $errors->receiveStock->any())
<dialog id="receiveModal" class="modal-box receive-modal" aria-labelledby="receiveStockTitle" @if($retryReceive) data-receive-errors @endif>
    <div class="modal-header">
        <h2 id="receiveStockTitle"><i class="fa-solid fa-box" aria-hidden="true"></i> Receive Stock</h2>
        <button type="button" class="close-btn" data-close-receive aria-label="Close Receive Stock">&times;</button>
    </div>

    <form action="{{ route('inventory.updateStock') }}" method="POST" id="receiveStockForm">
        @csrf
        <input type="hidden" name="selection_count" value="0">
        @if($retryReceive)
            <div class="alert-error" role="alert">
                <ul>
                    @foreach($errors->receiveStock->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="receive-selectors">
            <div class="form-group">
                <label for="receiveSupplier">Supplier</label>
                <select id="receiveSupplier" name="supplier" required @disabled($receiveSuppliers->isEmpty()) autofocus>
                    <option value="">Select supplier</option>
                    @foreach($receiveSuppliers as $supplier => $orders)
                        <option value="{{ $supplier }}" @selected($retryReceive && old('supplier') === (string) $supplier)>{{ $supplier }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="stockDestination">Receive into</label>
                <select name="destination" id="stockDestination">
                    <option value="store">Store</option>
                    <option value="warehouse" @selected($retryReceive && old('destination') === 'warehouse')>Warehouse</option>
                </select>
            </div>
        </div>

        <p class="receive-help-text" id="receiveProductHint" role="status">
            {{ $receiveSuppliers->isEmpty() ? 'There are no open purchase orders with stock to receive.' : 'Select a supplier to see its outstanding products.' }}
        </p>

        <div>
            <div class="receive-products">
                @foreach($receiveSuppliers as $supplier => $orders)
                    <fieldset data-supplier-products="{{ $supplier }}" hidden disabled>
                        <legend>Products to receive</legend>
                        <div class="receive-product-list">
                            @foreach($orders as $order)
                                @foreach($order->items as $item)
                                    @php($product = $item->product)
                                    @php($remaining = $item->quantity - $item->received_quantity)
                                    @php($oldQuantity = $retryReceive ? old("items.{$item->id}.quantity") : null)
                                    @php($oldPrice = $retryReceive ? old("items.{$item->id}.store_price") : null)
                                    <div class="receive-product">
                                        <label class="receive-product-option">
                                            <input type="checkbox" data-receive-line
                                                @checked($retryReceive && is_array(old("items.{$item->id}")))>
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
                                        <fieldset class="receive-inputs" hidden disabled>
                                            <legend>Receiving details</legend>
                                            <input type="hidden" name="items[{{ $item->id }}][purchase_order_item_id]" value="{{ $item->id }}">
                                            <input type="hidden" name="items[{{ $item->id }}][purchase_order_id]" value="{{ $order->id }}">
                                            <input type="hidden" name="items[{{ $item->id }}][product_id]" value="{{ $product->id }}">
                                            <input type="hidden" name="items[{{ $item->id }}][expected_received]" value="{{ $item->received_quantity }}">
                                            <div class="form-group">
                                                <label for="receiveQuantity{{ $item->id }}">Quantity received</label>
                                                <input type="number" name="items[{{ $item->id }}][quantity]" id="receiveQuantity{{ $item->id }}"
                                                    min="1" max="{{ $remaining }}" step="1" required value="{{ is_scalar($oldQuantity) ? $oldQuantity : $remaining }}">
                                            </div>
                                            <div class="form-group" data-receive-store-price>
                                                <label for="receiveStorePrice{{ $item->id }}">New store price (optional)</label>
                                                <input type="number" name="items[{{ $item->id }}][store_price]" id="receiveStorePrice{{ $item->id }}"
                                                    min="0.01" max="99999999.99" step="0.01" value="{{ is_scalar($oldPrice) ? $oldPrice : '' }}">
                                            </div>
                                        </fieldset>
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>

        </div>

        <div class="modal-actions">
            <button type="button" class="cancel-btn" data-close-receive>Cancel</button>
            <button type="submit" class="submit-btn" disabled>
                <i class="fa-solid fa-box" aria-hidden="true"></i> Receive Stock
            </button>
        </div>
    </form>
</dialog>
