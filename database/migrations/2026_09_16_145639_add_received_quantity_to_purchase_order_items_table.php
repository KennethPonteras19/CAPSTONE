<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('purchase_order_items', 'received_quantity')) {
            Schema::table('purchase_order_items', function (Blueprint $table) {
                $table->integer('received_quantity')->default(0)->after('quantity');
            });
        }
    }

    public function down(): void
    {
        // The earlier purchase-order-items migration owns this column.
    }
};
