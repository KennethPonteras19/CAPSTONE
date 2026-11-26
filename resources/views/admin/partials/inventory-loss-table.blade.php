<table class="inventory-loss-table">
    <thead>
        <tr>
            <th scope="col">Date recorded</th>
            <th scope="col">Item</th>
            <th scope="col">Quantity lost</th>
            <th scope="col">Cause of loss</th>
            <th scope="col">Recorded by</th>
        </tr>
    </thead>
    <tbody>
        @forelse($inventoryLosses as $loss)
            <tr>
                <td>{{ $loss->created_at->format('M j, Y h:i A') }}</td>
                <th scope="row">{{ $loss->item_name }}</th>
                <td>{{ rtrim(rtrim($loss->quantity, '0'), '.') }} {{ $loss->unit }}</td>
                <td>{{ $loss->cause }}</td>
                <td>{{ $loss->recorded_by }}</td>
            </tr>
        @empty
            <tr><td colspan="5">No inventory losses recorded.</td></tr>
        @endforelse
    </tbody>
</table>
