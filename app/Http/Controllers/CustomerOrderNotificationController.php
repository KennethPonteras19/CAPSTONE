<?php

namespace App\Http\Controllers;

use App\Models\CustomerOrderNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerOrderNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['before' => ['nullable', 'integer', 'min:1']]);
        $notifications = $this->forCustomer($request);
        $unread = (clone $notifications)->whereNull('read_at')->count();
        if ($request->boolean('summary')) {
            return $this->respond(['unread' => $unread]);
        }

        if (isset($data['before'])) {
            $notifications->where('id', '<', $data['before']);
        }

        $notifications = $notifications->with('order:id,number,display_number')->latest('id')->limit(11)->get();
        $page = $notifications->take(10);

        return $this->respond([
            'unread' => $unread,
            'next' => $notifications->count() > $page->count() ? $page->last()->id : null,
            'updates' => $page->map(fn (CustomerOrderNotification $notification) => [
                'id' => $notification->id,
                'message' => $notification->message,
                'orderNumber' => $notification->order->display_number,
                'orderUrl' => route('customer.checkout.order-status', ['number' => $notification->order->display_number]),
                'timestamp' => $notification->created_at->toIso8601String(),
                'date' => $notification->created_at->format('M j, Y · g:i A'),
            ]),
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['through' => ['required', 'integer', 'min:1']]);
        $unread = $this->forCustomer($request)->whereNull('read_at');
        (clone $unread)->where('id', '<=', $data['through'])->update(['read_at' => now()]);

        return $this->respond(['unread' => $unread->count()]);
    }

    public function clear(Request $request): JsonResponse
    {
        $data = $request->validate(['through' => ['required', 'integer', 'min:1']]);
        $notifications = $this->forCustomer($request);
        (clone $notifications)->where('id', '<=', $data['through'])->update(['dismissed_at' => now()]);

        return $this->respond(['unread' => $notifications->whereNull('read_at')->count()]);
    }

    private function forCustomer(Request $request): Builder
    {
        return CustomerOrderNotification::whereNull('dismissed_at')
            ->whereHas('order', fn (Builder $orders) => $orders
                ->placedOnline()->where('customer_id', $request->user('customer')->id));
    }

    private function respond(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
