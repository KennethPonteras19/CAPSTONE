<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Services\SalesForecastService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request, SalesForecastService $forecastService)
    {
        $filters = $request->validate([
            'history' => ['sometimes', 'string', Rule::in(array_keys(SalesForecastService::HISTORY_PERIODS))],
            'forecast' => ['sometimes', 'string', Rule::in(array_keys(SalesForecastService::FORECAST_PERIODS))],
            'alerts_page' => ['sometimes', 'integer', 'min:1'],
            'orders_page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $forecasting = $forecastService->dashboard(
            $filters['history'] ?? 'last_7_days',
            $filters['forecast'] ?? 'next_7_days'
        );
        $historyPeriods = SalesForecastService::HISTORY_PERIODS;
        $forecastPeriods = SalesForecastService::FORECAST_PERIODS;

        // 1. TODAY SALES
        $todaySales = Sale::whereDate('created_at', Carbon::today())->sum('total_amount') ?? 0;

        // 2. TOTAL TRANSACTIONS TODAY
        $transactions = Sale::whereDate('created_at', Carbon::today())->count();

        // 3. TOTAL PRODUCTS
        $products = Product::count();

        // Keep existing installations able to open the admin dashboard until
        // the reorder-threshold migration has been applied.
        $hasReorderThreshold = Schema::hasColumn('products', 'reorder_threshold');
        // 4. LOW STOCK COUNT
        $lowStockCount = $hasReorderThreshold
            ? Product::whereRaw('stock <= reorder_threshold')->count()
            : Product::where('stock', '<=', 5)->count();

        // 5. RECENT SALES
        $recentSales = Sale::latest()->orderByDesc('id')
            ->paginate(5, ['*'], 'orders_page')->withQueryString()->fragment('recent-orders');
        $notificationSales = Sale::latest()->orderByDesc('id')->limit(3)->get();

        // 7. INVENTORY ALERTS & NOTIFICATION DATA
        $outOfStockProducts = Product::where('stock', 0)->latest()->get();
        $lowStockQuery = Product::where('stock', '>', 0);
        $lowStockQuery = $hasReorderThreshold
            ? $lowStockQuery->whereRaw('stock <= reorder_threshold')
            : $lowStockQuery->where('stock', '<=', 5);
        $lowStockProducts = $lowStockQuery->latest()->get();

        $stockAlertQuery = $hasReorderThreshold
            ? Product::whereRaw('stock <= reorder_threshold')
            : Product::where('stock', '<=', 5);
        $stockAlertItems = $stockAlertQuery->orderBy('id')
            ->paginate(5, ['*'], 'alerts_page')->withQueryString()->fragment('stock-alerts');

        // Count for notification badge
        $notificationCount = $outOfStockProducts->count() + $lowStockProducts->count();

        return view('admin.dashboard', compact(
            'todaySales',
            'transactions',
            'products',
            'lowStockCount',
            'recentSales',
            'notificationSales',
            'forecasting',
            'historyPeriods',
            'forecastPeriods',
            'outOfStockProducts',
            'lowStockProducts',
            'stockAlertItems',
            'notificationCount'
        ));
    }
}
