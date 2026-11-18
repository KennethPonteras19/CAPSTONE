<?php 


namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StaffDashboardController extends Controller
{
    public function index()
    {
        $today = Sale::whereDate('created_at', today());

        // Keep staff sign-in working on installations that have not yet run
        // the migration adding per-product reorder thresholds.
        $hasReorderThreshold = Schema::hasColumn('products', 'reorder_threshold');
        $lowStockQuery = $hasReorderThreshold
            ? Product::whereRaw('stock <= reorder_threshold')
            : Product::where('stock', '<=', 5);

        return view('staff.dashboard', [
            'metrics' => [
                "Today's Sales" => '₱' . number_format(
                    (clone $today)->sum('total_amount'),
                    2
                ),

                'Outstanding Balance' => '₱' . number_format(
                    Sale::sum(DB::raw('total_amount - paid_amount')),
                    2
                ),

                'Transactions Today' => (clone $today)
                    ->distinct()
                    ->count('receipt_no'),

                'Pending Orders' => Order::whereIn('status', [
                    'Pending',
                    'Processing',
                    'Ready',
                    'Out for Delivery',
                ])->count(),

                'Pending Deliveries' => Order::where('type', 'Delivery')
                    ->whereIn('status', ['Pending', 'Processing', 'Ready', 'Out for Delivery'])
                    ->count(),

                'Low Stock Items' => (clone $lowStockQuery)
                    ->where('stock', '>', 0)
                    ->count(),
            ],

            'topProducts' => Sale::where(
                'created_at',
                '>=',
                now()->subDays(30)
            )
                ->select('item_name')
                ->selectRaw('SUM(qty) as quantity')
                ->groupBy('item_name')
                ->orderByDesc('quantity')
                ->limit(5)
                ->get(),

            // Show out-of-stock products first, then low-stock products.
            'lowStock' => $lowStockQuery
                ->orderBy('stock')
                ->orderBy('name')
                ->paginate(5, ['*'], 'stock_alerts_page')
                ->withQueryString(),

            'recentOrders' => Order::latest('id')
                ->paginate(5, ['*'], 'recent_orders_page')
                ->withQueryString(),

        ]);
    }
}
