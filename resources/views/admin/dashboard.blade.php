
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Dashboard | TMTA POS</title>

    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}?v={{ filemtime(public_path('css/dashboard.css')) }}">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <!-- CHART JS -->
    <script nonce="{{ Vite::cspNonce() }}" src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js" integrity="sha384-jb8JQMbMoBUzgWatfe6COACi2ljcDdZQ2OxczGA3bGNeWe+6DChMTBJemed7ZnvJ" crossorigin="anonymous"></script>

    <style>
        /* =====================================
           STOCK ALERTS DROPDOWN
        ===================================== */

        .stock-alert-card {
            min-width: 0;
            overflow: hidden;
        }

        .stock-alert-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            cursor: pointer;
            list-style: none;
            padding: 0;
        }

        .stock-alert-header::-webkit-details-marker {
            display: none;
        }

        .stock-alert-title {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .stock-alert-title h3 {
            margin: 0;
        }

        .stock-alert-count {
            background: #e8eef6;
            color: #0b1f3a;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .stock-alert-arrow {
            color: #64748b;
            transition: transform 0.25s ease;
        }

        .stock-alert-card[open] .stock-alert-arrow {
            transform: rotate(180deg);
        }

        /* Alert list */
        .stock-alert-card .alerts {
            list-style: none;
            padding: 12px 0 0;
            margin: 15px 0 0;
            border-top: 1px solid #e2e8f0;
        }

        .stock-alert-card .alerts li {
            display: grid;
            grid-template-columns: 24px minmax(0, 1fr) auto;
            align-items: center;
            gap: 14px;
            padding: 14px 0;
            border-bottom: 1px solid #e2e8f0;
            min-width: 0;
        }

        .stock-alert-card .alerts li:last-child {
            border-bottom: none;
        }

        /* Product icons */
        .stock-alert-card .stock-alert-icon {
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 17px;
        }

        .stock-alert-card .stock-alert-icon .fa-circle-exclamation {
            color: #c52222;
        }

        .stock-alert-card .stock-alert-icon .fa-triangle-exclamation {
            color: #b77900;
        }

        .stock-alert-card .stock-alert-icon .fa-circle-check {
            color: #15803d;
        }

        /* Product name */
        .stock-alert-card .stock-alert-name {
            min-width: 0;
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            overflow: hidden;
            line-height: 1.4;
            overflow-wrap: anywhere;
            color: #0b1f3a;
        }

        /* Status badges */
        .stock-alert-card .stock-status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            justify-self: end;
        }

        .stock-alert-card .out-of-stock {
            background: #fbdada;
            color: #991b1b;
        }

        .stock-alert-card .low-stock {
            background: #fff1cc;
            color: #946200;
        }

        .stock-alert-card .in-stock {
            background: #dcfce7;
            color: #166534;
        }

        /* Empty stock alerts */
        .stock-alert-card .no-stock-alert {
            display: flex;
            align-items: center;
            gap: 12px;
            color: #15803d;
            padding: 15px 0;
        }

        /* Dropdown animation */
        .stock-alert-card .alerts {
            animation: stockAlertOpen 0.2s ease;
        }
        
/* =====================================
   RECENT ORDERS DROPDOWN
===================================== */

.recent-orders-card {
    min-width: 0;
    overflow: hidden;
}

.recent-orders-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    cursor: pointer;
    list-style: none;
}

.recent-orders-header::-webkit-details-marker {
    display: none;
}

.recent-orders-title {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

.recent-orders-title h3 {
    margin: 0;
}

.recent-orders-count {
    background: #e8eef6;
    color: #0b1f3a;
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.recent-orders-arrow {
    color: #64748b;
    transition: transform 0.25s ease;
}

.recent-orders-card[open] .recent-orders-arrow {
    transform: rotate(180deg);
}

.recent-orders-card .table-responsive {
    margin-top: 18px;
    padding-top: 12px;
    border-top: 1px solid #e2e8f0;
}

.recent-orders-card[open] .table-responsive {
    animation: stockAlertOpen 0.2s ease;
}


        @keyframes stockAlertOpen {
            from {
                opacity: 0;
                transform: translateY(-5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Responsive */
        @media (max-width: 600px) {
            .stock-alert-card .alerts li {
                gap: 9px;
                padding: 13px 0;
            }

            .stock-alert-card .stock-alert-name {
                font-size: 13px;
            }

            .stock-alert-card .stock-status {
                font-size: 10px;
                padding: 6px 8px;
            }
        }

        @media (max-width: 400px) {
            .stock-alert-card .alerts li {
                grid-template-columns: 20px minmax(0, 1fr);
            }

            .stock-alert-card .stock-status {
                grid-column: 2;
                justify-self: start;
                margin-top: 5px;
            }
        }
    </style>

    @include('admin.partials.assets')
</head>

<body class="admin-workspace dashboard-theme">

    <!-- SIDEBAR -->
    @include('partials.workspace.sidebar')


    <!-- MAIN -->
    <div class="main admin-page">
        <x-admin-page-header title="Dashboard" subtitle="Overview">
                <!-- NOTIFICATION WRAPPER -->
                <div class="notification-wrapper">

                    <button type="button" class="notification-btn" id="notificationBtn" aria-label="Notifications">
                        <i class="fa-solid fa-bell"></i>

                        @if($notificationCount > 0)
                            <span class="notification-badge" id="notificationBadge">
                                {{ $notificationCount > 99 ? '99+' : $notificationCount }}
                            </span>
                        @endif
                    </button>


                    <!-- NOTIFICATION DROPDOWN -->
                    <div class="notification-dropdown" id="notificationDropdown">

                        <div class="notification-header">

                            <div>
                                <h3>Notifications</h3>

                                <span id="notificationSubtitle">
                                    {{ $notificationCount }} alert{{ $notificationCount != 1 ? 's' : '' }}
                                </span>
                            </div>

                            <button id="markAllBtn">
                                Mark all as read
                            </button>

                        </div>


                        <div class="notification-list" id="notificationList">

                            <!-- OUT OF STOCK -->
                            @foreach($outOfStockProducts as $product)

                                <div class="notification-item danger">

                                    <div class="notification-icon">
                                        <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                                    </div>

                                    <div class="notification-content">

                                        <strong>Out of Stock</strong>

                                        <p>
                                            {{ $product->name }} is out of stock.
                                        </p>

                                        <small>
                                            <i class="fa-regular fa-clock"></i>
                                            Inventory Alert
                                        </small>

                                    </div>

                                </div>

                            @endforeach


                            <!-- LOW STOCK -->
                            @foreach($lowStockProducts as $product)

                                <div class="notification-item warning">

                                    <div class="notification-icon">
                                        <i class="fa-solid fa-triangle-exclamation"></i>
                                    </div>

                                    <div class="notification-content">

                                        <strong>Low Stock</strong>

                                        <p>
                                            {{ $product->name }} only has
                                            <b>{{ $product->stock }}</b> item(s) left.
                                        </p>

                                        <small>
                                            <i class="fa-regular fa-clock"></i>
                                            Inventory Alert
                                        </small>

                                    </div>

                                </div>

                            @endforeach


                            <!-- RECENT SALES -->
                            @foreach($notificationSales as $sale)

                                <div class="notification-item success">

                                    <div class="notification-icon">
                                        <i class="fa-solid fa-receipt"></i>
                                    </div>

                                    <div class="notification-content">

                                        <strong>New Transaction</strong>

                                        <p>
                                            Transaction #{{ $sale->id }}
                                            worth ₱{{ number_format($sale->total_amount, 2) }}
                                        </p>

                                        <small>
                                            <i class="fa-regular fa-clock"></i>
                                            {{ $sale->created_at->diffForHumans() }}
                                        </small>

                                    </div>

                                </div>

                            @endforeach


                            @if($notificationCount == 0 && $notificationSales->isEmpty())

                                <div class="no-notifications">

                                    <i class="fa-regular fa-bell-slash"></i>

                                    <h4>No notifications</h4>

                                    <p>You're all caught up!</p>

                                </div>

                            @endif

                        </div>


                        <div class="notification-footer">

                            <a href="{{ route('inventory.management') }}">
                                View Inventory
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                        </div>

                    </div>

                </div>


        </x-admin-page-header>


        <!-- METRIC CARDS -->
        <div class="ui-metrics">

            <x-metric
                label="Today Sales"
                :value="'₱'.number_format($todaySales, 2)"
                tone="success"
                icon="fa-peso-sign"
            />

            <x-metric
                label="Transactions"
                :value="number_format($transactions)"
                tone="info"
                icon="fa-receipt"
            />

            <x-metric
                label="Products"
                :value="number_format($products)"
                tone="info"
                icon="fa-box"
            />

            <x-metric
                label="Low Stock"
                :value="number_format($lowStockCount)"
                tone="warning"
                icon="fa-triangle-exclamation"
            />

        </div>


        <!-- DASHBOARD GRID -->
        <div class="dashboard-grid">


            <!-- =====================================
                 SALES FORECASTING
            ====================================== -->

            <section class="card large forecasting" id="forecasting" aria-labelledby="forecasting-title">

                <div class="card-header forecasting-header">

                    <div>

                        <h3 id="forecasting-title">
                            Sales Forecasting
                        </h3>

                        <p class="forecast-note">
                            Compare recorded sales and estimates in Philippine pesos. The view updates when you change either period.
                        </p>

                    </div>

                    <span class="forecast-badge">
                        Sales outlook
                    </span>

                </div>


                <!-- FORECAST FILTERS -->
                <form method="GET" action="{{ route('dashboard') }}#forecasting" class="forecast-filters">

                    <div>

                        <label for="history-period">
                            Sales history
                        </label>

                        <select id="history-period" name="history">

                            @foreach($historyPeriods as $value => $label)

                                <option
                                    value="{{ $value }}"
                                    @selected($forecasting['history']['period'] === $value)
                                >
                                    {{ $label }}
                                </option>

                            @endforeach

                        </select>

                    </div>


                    <div>

                        <label for="forecast-period">
                            Forecast period
                        </label>

                        <select id="forecast-period" name="forecast">

                            @foreach($forecastPeriods as $value => $label)

                                <option
                                    value="{{ $value }}"
                                    @selected($forecasting['forecast']['period'] === $value)
                                >
                                    {{ $label }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                </form>


                @if($errors->has('history') || $errors->has('forecast'))

                    <p role="alert" class="forecast-empty">
                        Choose one of the available history and forecast periods.
                    </p>

                @endif


                <!-- FORECAST PANELS -->
                <div class="forecast-panels">


                    <!-- ACTUAL SALES -->
                    <div class="forecast-panel">

                        <h4>
                            Actual sales · {{ $historyPeriods[$forecasting['history']['period']] }}
                        </h4>

                        <p class="forecast-note">
                            {{ $forecasting['history']['range'] }}
                        </p>


                        <div class="ui-metrics">

                            <x-metric
                                label="Total sales"
                                :value="'₱'.number_format($forecasting['history']['total'], 2)"
                                icon="fa-chart-line"
                            />

                            <x-metric
                                label="Daily average"
                                :value="'₱'.number_format($forecasting['history']['daily_average'], 2)"
                                icon="fa-chart-line"
                            />

                        </div>


                        @unless($forecasting['history']['has_sales'])

                            <p class="forecast-empty">
                                No sales recorded in this period.
                            </p>

                        @endunless


                        <div class="forecast-chart">

                            <canvas
                                id="salesChart"
                                role="img"
                                aria-label="Historical sales chart for {{ $forecasting['history']['range'] }}"
                            ></canvas>

                        </div>


                        <p class="forecast-note">
                            @if($forecasting['history']['period'] === 'today')
                                Shows sales recorded so far today.
                            @else
                                {{ $forecasting['history']['grouping'] }} through yesterday.
                                Select Today to see sales recorded so far today.
                                Month, quarter, and year cover the last 1, 3, and 12 months.
                            @endif
                        </p>

                    </div>



                    <!-- PREDICTED SALES -->
                    <div class="forecast-panel forecast-panel-future">

                        <h4>
                            Predicted sales · {{ $forecastPeriods[$forecasting['forecast']['period']] }}
                        </h4>

                        <p class="forecast-note">
                            {{ $forecasting['forecast']['range'] }}
                        </p>


                        <div class="ui-metrics">

                            <x-metric
                                label="Estimated total"
                                :value="$forecasting['forecast']['available'] ? '₱'.number_format($forecasting['forecast']['total'], 2) : '—'"
                                icon="fa-chart-line"
                            />

                            <x-metric
                                label="Estimated daily average"
                                :value="$forecasting['forecast']['available'] ? '₱'.number_format($forecasting['forecast']['daily_average'], 2) : '—'"
                                icon="fa-chart-line"
                            />

                        </div>


                        @if($forecasting['forecast']['available'])

                            <div class="forecast-chart">

                                <canvas
                                    id="forecastChart"
                                    role="img"
                                    aria-label="Estimated daily sales chart for {{ $forecasting['forecast']['range'] }}"
                                ></canvas>

                            </div>

                        @else

                            <div class="forecast-unavailable">

                                <i class="fa-solid fa-chart-line" aria-hidden="true"></i>

                                <h4>Not enough sales history yet</h4>

                                <p>
                                    A forecast needs 14 completed days of history, starting with the first recorded sale.
                                    Sales history currently covers <strong>{{ $forecasting['forecast']['training_days'] }} of the 14 required days</strong>.
                                </p>

                            </div>

                        @endif


                        <p class="forecast-note">
                            @if($forecasting['forecast']['period'] === 'today')
                                Today's forecast estimates the full day's sales using past sales patterns.
                            @else
                                Future forecasts start tomorrow. Select Today for an estimate of today's full-day sales.
                            @endif
                        </p>

                    </div>

                </div>


                <!-- FORECAST METHOD -->
                <div class="forecast-method">
                    <h4>How the forecast is calculated</h4>
                    <p>
                        Each day is estimated from sales on the same day of the week. For example, a Monday forecast uses
                        the average of recent Mondays. The calculation uses up to 8 weeks of completed days, including days with zero sales.
                    </p>
                    @if($forecasting['forecast']['training_range'])
                        <p>
                            Sales history used covers {{ $forecasting['forecast']['training_days'] }} completed {{ Str::plural('day', $forecasting['forecast']['training_days']) }}
                            ({{ $forecasting['forecast']['training_range'] }}).
                        </p>
                    @endif
                    <p>
                        Booked sales count whether paid or unpaid. Cancelled orders, held orders, and quotations are excluded.
                        Promotions and holidays can affect actual sales.
                    </p>
                </div>


                <p id="chart-unavailable" class="forecast-empty" hidden>
                    Charts could not load. Sales totals and estimates are shown above.
                </p>


                <noscript>

                    <p class="forecast-note">
                        Enable JavaScript to view the charts and change periods.
                    </p>

                </noscript>

            </section>



            <!-- =====================================
                 STOCK ALERTS DROPDOWN
            ====================================== -->

            <details class="card large stock-alert-card" id="stock-alerts" @if(request()->has('alerts_page')) open @endif>

                <summary class="stock-alert-header">

                    <div class="stock-alert-title">

                        <h3>Stock Alerts</h3>

                        <span class="stock-alert-count">
                            {{ $stockAlertItems->total() }} Alerts
                        </span>

                    </div>

                    <i class="fa-solid fa-chevron-down stock-alert-arrow"></i>

                </summary>


                <ul class="alerts">

                    @forelse($stockAlertItems as $item)

                        <li>

                            <!-- PRODUCT ICON -->
                            <span class="stock-alert-icon" aria-hidden="true">

                                @if($item->stock <= 0)

                                    <i class="fa-solid fa-circle-exclamation"></i>

                                @elseif($item->stock <= ($item->reorder_threshold ?? 5))

                                    <i class="fa-solid fa-triangle-exclamation"></i>

                                @else

                                    <i class="fa-solid fa-circle-check"></i>

                                @endif

                            </span>


                            <!-- PRODUCT NAME -->
                            <span
                                class="stock-alert-name"
                                title="{{ $item->name }}"
                            >
                                @moduleRoute('admin', 'inventory.management')
                                    <a class="dashboard-record-link" href="{{ route('inventory.management', ['product_id' => $item->id]).'#inventory-products' }}">
                                        {{ $item->name }}
                                    </a>
                                @else
                                    {{ $item->name }}
                                @endmoduleRoute
                            </span>


                            <!-- STOCK STATUS -->
                            @if($item->stock <= 0)

                                <b class="stock-status out-of-stock">
                                    Out of Stock
                                </b>

                            @elseif($item->stock <= ($item->reorder_threshold ?? 5))

                                <b class="stock-status low-stock">
                                    Low Stock
                                </b>

                            @else

                                <b class="stock-status in-stock">
                                    In Stock
                                </b>

                            @endif

                        </li>

                    @empty

                        <li class="no-stock-alert">

                            <i class="fa-solid fa-circle-check"></i>

                            All products have sufficient stock.

                        </li>

                    @endforelse

                </ul>

                @include('partials.dashboard-pagination', ['paginator' => $stockAlertItems, 'label' => 'Stock alert pages'])

            </details>



            
<!-- =====================================
     RECENT ORDERS DROPDOWN
====================================== -->

<details class="card large recent-orders-card" id="recent-orders" @if(request()->has('orders_page')) open @endif>

    <summary class="recent-orders-header">

        <div class="recent-orders-title">
            <h3>Recent Orders</h3>

            <span class="recent-orders-count">
                {{ $recentSales->total() }} Orders
            </span>
        </div>

        <i class="fa-solid fa-chevron-down recent-orders-arrow"></i>

    </summary>

    <div class="table-responsive"
         role="region"
         aria-label="Recent orders"
         tabindex="0">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Date</th>
                    <th>Total</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                @forelse($recentSales as $sale)

                    <tr>
                        <td>
                            @moduleRoute('admin', 'sales')
                                <a class="dashboard-record-link" href="{{ route('sales', ['sale_id' => $sale->id]).'#sales-transactions' }}">
                                    #{{ $sale->id }}
                                </a>
                            @else
                                #{{ $sale->id }}
                            @endmoduleRoute
                        </td>

                        <td>
                            {{ $sale->created_at->format('M d, Y') }}
                        </td>

                        <td>
                            ₱{{ number_format($sale->total_amount, 2) }}
                        </td>

                        <td class="status-ok">
                            {{ $sale->status ?? 'Completed' }}
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="4" style="text-align:center;">
                            No recent orders found.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    @include('partials.dashboard-pagination', ['paginator' => $recentSales, 'label' => 'Recent order pages'])

</details>


                </div>

            </div>


        </div>
        <!-- END DASHBOARD GRID -->

    </div>
    <!-- END MAIN -->



    <!-- =====================================
         JAVASCRIPT
    ====================================== -->

    <script nonce="{{ Vite::cspNonce() }}">

        // =====================================
        // CHART INTEGRATION
        // =====================================

        document.addEventListener("DOMContentLoaded", function () {

            const forecasting = {{ Illuminate\Support\Js::from($forecasting) }};


            // AUTOMATIC FILTER UPDATE
            document.querySelectorAll('.forecast-filters select').forEach(select => {

                select.addEventListener('change', () => {
                    select.form.requestSubmit();
                });

            });


            const peso = new Intl.NumberFormat('en-PH', {
                style: 'currency',
                currency: 'PHP'
            });


            // SALES CHART FUNCTION
            const salesCharts = [];
            function updateChartTheme() {
                const dark = document.documentElement.dataset.theme === 'dark';
                const text = dark ? '#c6d5e9' : '#475467';
                const grid = dark ? '#3b526d' : '#e5eaf0';
                salesCharts.forEach(chart => {
                    chart.options.plugins.legend.labels.color = text;
                    for (const axis of ['x', 'y']) {
                        chart.options.scales[axis].ticks.color = text;
                        chart.options.scales[axis].grid.color = grid;
                        chart.options.scales[axis].border.color = grid;
                    }
                    const dataset = chart.data.datasets[0];
                    const predicted = dataset.borderDash.length > 0;
                    dataset.borderColor = predicted
                        ? (dark ? '#b99aff' : '#7c3aed')
                        : (dark ? '#7cc4ff' : '#2185d0');
                    chart.update('none');
                });
            }

            function salesChart(id, series, predicted) {

                const canvas = document.getElementById(id);

                if (!canvas) return;


                const chart = new Chart(canvas, {

                    type: 'line',

                    data: {

                        labels: series.labels,

                        datasets: [{

                            label: predicted
                                ? 'Estimated sales (₱)'
                                : 'Actual sales (₱)',

                            data: series.values,

                            borderColor: predicted
                                ? '#7c3aed'
                                : '#2185d0',

                            backgroundColor: predicted
                                ? 'rgba(124, 58, 237, 0.08)'
                                : 'rgba(33, 133, 208, 0.08)',

                            borderDash: predicted ? [6, 4] : [],

                            pointRadius: series.labels.length > 14 ? 2 : 3,

                            fill: true,

                            tension: 0.15

                        }]

                    },


                    options: {

                        responsive: true,

                        maintainAspectRatio: false,


                        plugins: {

                            legend: {
                                display: true,
                                labels: { font: { size: 13 } },
                                onClick: predicted ? Chart.defaults.plugins.legend.onClick : () => {}
                            },

                            tooltip: {
                                titleFont: { size: 13 },
                                bodyFont: { size: 13 },

                                callbacks: {

                                    label: context =>
                                        context.dataset.label + ': ' +
                                        peso.format(context.parsed.y)

                                }

                            }

                        },


                        scales: {

                            x: {

                                ticks: {
                                    font: { size: 13 },
                                    maxTicksLimit: 6,
                                    maxRotation: 0
                                },

                                grid: {
                                    display: false
                                }

                            },


                            y: {

                                beginAtZero: true,

                                ticks: {

                                    font: { size: 13 },
                                    callback: value => peso.format(value)

                                }

                            }

                        }

                    }

                });
                salesCharts.push(chart);

            }



            // LOAD CHARTS
            if (typeof Chart !== 'undefined') {

                salesChart('salesChart', forecasting.history, false);

                salesChart('forecastChart', forecasting.forecast, true);
                updateChartTheme();
                new MutationObserver(updateChartTheme).observe(document.documentElement, {
                    attributes: true,
                    attributeFilter: ['data-theme']
                });

            } else {

                document.getElementById('chart-unavailable').hidden = false;

            }



            // =====================================
            // NOTIFICATION DEDUPLICATION
            // =====================================

            const currentNotifState =
                "{{ $notificationCount }}_" +
                "{{ $outOfStockProducts->pluck('id')->join('-') }}_" +
                "{{ $lowStockProducts->pluck('id')->join('-') }}_" +
                "{{ $notificationSales->first()?->id ?? 0 }}";


            const lastClearedState = localStorage.getItem('notifications_cleared_state');


            if (lastClearedState === currentNotifState) {

                renderNotificationsCleared();

            }

        });



        // =====================================
        // NOTIFICATION TOGGLE
        // =====================================

        const notificationBtn = document.getElementById('notificationBtn');

        const notificationDropdown = document.getElementById('notificationDropdown');


        if (notificationBtn && notificationDropdown) {

            notificationBtn.addEventListener('click', function(event) {

                event.stopPropagation();

                notificationDropdown.classList.toggle('show');

            });


            document.addEventListener('click', function(event) {

                if (
                    !notificationDropdown.contains(event.target) &&
                    !notificationBtn.contains(event.target)
                ) {

                    notificationDropdown.classList.remove('show');

                }

            });

        }



        // =====================================
        // MARK ALL NOTIFICATIONS AS READ
        // =====================================

        function markNotificationsRead() {

            const currentNotifState =
                "{{ $notificationCount }}_" +
                "{{ $outOfStockProducts->pluck('id')->join('-') }}_" +
                "{{ $lowStockProducts->pluck('id')->join('-') }}_" +
                "{{ $notificationSales->first()?->id ?? 0 }}";


            localStorage.setItem(
                'notifications_cleared_state',
                currentNotifState
            );


            renderNotificationsCleared();

        }



        // =====================================
        // RENDER CLEARED NOTIFICATIONS
        // =====================================

        function renderNotificationsCleared() {

            const list = document.getElementById('notificationList');


            if (list) {

                list.innerHTML = `
                    <div class="no-notifications">

                        <i class="fa-regular fa-bell-slash"></i>

                        <h4>No notifications</h4>

                        <p>You're all caught up!</p>

                    </div>
                `;

            }


            const badge = document.getElementById('notificationBadge');

            if (badge) {
                badge.style.display = 'none';
            }


            const button = document.getElementById('markAllBtn');

            if (button) {
                button.innerText = 'All caught up';
            }


            const subtitle = document.getElementById('notificationSubtitle');

            if (subtitle) {
                subtitle.innerText = '0 alerts';
            }

        }

        document.getElementById('markAllBtn')?.addEventListener('click', markNotificationsRead);
    </script>

</body>
</html>
