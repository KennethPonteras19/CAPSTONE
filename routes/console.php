<?php

use App\Services\StaffOrderService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('orders:expire-payment-references', function (StaffOrderService $workflow) {
    $count = $workflow->expireDuePaymentReferences();
    $this->info("Cancelled {$count} order(s) with expired payment references.");
})->purpose('Cancel unpaid online orders with no reference after their deadline');

Schedule::command('orders:expire-payment-references')->everyMinute()->withoutOverlapping(5);
