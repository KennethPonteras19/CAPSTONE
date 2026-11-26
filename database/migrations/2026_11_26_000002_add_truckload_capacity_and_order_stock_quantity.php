<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->decimal('truck_load_quantity', 12, 3)->nullable()->after('truck_load_price');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('stock_quantity', 12, 3)->unsigned()->nullable()->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('stock_quantity');
        });

        Schema::table('consumables', function (Blueprint $table) {
            $table->dropColumn('truck_load_quantity');
        });
    }
};
