@foreach($order->items as $item)
    <tr>
        <th scope="row">{{ $item->name }}</th>
        <td class="order-number-cell">{{ (float) $item->quantity }} {{ $item->unit }}</td>
        <td class="order-number-cell">₱{{ number_format($item->total_amount, 2) }}</td>
    </tr>
@endforeach
