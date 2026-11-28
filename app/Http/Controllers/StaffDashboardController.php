<?php 


namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class StaffDashboardController extends Controller
{
    public function index()
    {
        $today = Sale::whereDate('created_at', today());

        $lowStockQuery = $this->lowStockQuery();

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

            'lowStock' => $this->paginateInventoryAlerts($lowStockQuery),

            'recentOrders' => Order::latest('id')
                ->paginate(5, ['*'], 'recent_orders_page')
                ->withQueryString(),

        ]);
    }

    public function inventoryAlerts()
    {
        $lowStock = $this->paginateInventoryAlerts($this->lowStockQuery());

        return response()->json([
            'html' => view('staff.partials.inventory-alerts', compact('lowStock'))->render(),
            'page' => $lowStock->currentPage(),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function lowStockQuery(): Builder
    {
        // Support installations that predate per-product reorder thresholds.
        return Schema::hasColumn('products', 'reorder_threshold')
            ? Product::whereRaw('stock <= reorder_threshold')
            : Product::where('stock', '<=', 5);
    }

    private function paginateInventoryAlerts(Builder $query): LengthAwarePaginator
    {
        $perPage = 5;
        $pageName = 'stock_alerts_page';
        $total = $query->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(Paginator::resolveCurrentPage($pageName), $lastPage);

        return $query->orderBy('stock')->orderBy('name')->orderBy('id')
            ->paginate($perPage, ['name', 'stock'], $pageName, $page, $total)
            ->withPath(route('dashboardstaff'))
            ->withQueryString()
            ->fragment('inventory-alerts');
    }
}
