<details class="panel inventory-loss-panel" @if($errors->inventoryLoss->any()) open @endif>
    <summary>Record stock loss</summary>
    @if($errors->inventoryLoss->any())
        <div class="alert-error" role="alert">
            <ul>
                @foreach($errors->inventoryLoss->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if($lossProducts->isEmpty() && $lossConsumables->isEmpty())
        <p>There is no unreserved store stock available to deduct.</p>
    @else
        <form method="POST" action="{{ route('inventory.losses.store') }}">
            @csrf
            <input type="hidden" name="loss_key" value="{{ old('loss_key') ?: (string) \Illuminate\Support\Str::uuid() }}">
            <div class="inventory-loss-fields">
                <div class="form-group">
                    <label for="loss-item">Item</label>
                    <select name="item" id="loss-item" required>
                        <option value="">Choose an item</option>
                        <optgroup label="Products">
                            @foreach($lossProducts as $product)
                                @php($value = 'product:'.$product->id)
                                <option value="{{ $value }}" @selected(old('item') === $value)>{{ $product->name }}@if($product->brand) ({{ $product->brand }})@endif — {{ $product->stock - $product->reserved_stock }} {{ $product->stock_unit }} available</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Consumables">
                            @foreach($lossConsumables as $consumable)
                                @php($value = 'consumable:'.$consumable->id)
                                <option value="{{ $value }}" @selected(old('item') === $value)>{{ $consumable->name }} — {{ round($consumable->stock - $consumable->reserved_stock, 3) }} {{ $consumable::unitLabel($consumable->unit ?? '') }} available</option>
                            @endforeach
                        </optgroup>
                    </select>
                </div>
                <div class="form-group">
                    <label for="loss-quantity">Quantity lost</label>
                    <input id="loss-quantity" type="number" name="loss_quantity" value="{{ old('loss_quantity') }}" min="0.001" step="0.001" required aria-describedby="loss-quantity-hint">
                    <small id="loss-quantity-hint">Use the item's stock unit. Products require whole numbers.</small>
                </div>
            </div>
            <div class="form-group">
                <label for="loss-cause">Cause of loss</label>
                <textarea id="loss-cause" name="cause" rows="2" maxlength="500" required>{{ old('cause') }}</textarea>
            </div>
            <div class="inventory-loss-actions">
                <button type="submit" class="receive-main-btn">Record and deduct stock</button>
                @moduleRoute('admin', 'reports')
                    <a class="dashboard-page" href="{{ route('reports') }}#inventory-losses">View inventory losses</a>
                @endmoduleRoute
            </div>
        </form>
    @endif
</details>
