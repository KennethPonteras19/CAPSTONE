<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentReferenceScreenshotController extends Controller
{
    public function customer(Request $request, string $number): StreamedResponse
    {
        $order = Order::placedOnline()->where('customer_id', $request->user('customer')->id)
            ->where('number', $number)->firstOrFail();

        return $this->download($order);
    }

    public function staff(Order $order): StreamedResponse
    {
        return $this->download($order);
    }

    private function download(Order $order): StreamedResponse
    {
        $path = $order->customer_payment_reference_screenshot;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->download($path, 'payment-reference.'.pathinfo($path, PATHINFO_EXTENSION));
    }
}
