<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('reserved_stock')->default(0);
        });
        Schema::table('consumables', function (Blueprint $table) {
            $table->decimal('reserved_stock', 12, 3)->unsigned()->default(0);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('stock_reserved')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('stock_reserved'));
        Schema::table('consumables', fn (Blueprint $table) => $table->dropColumn('reserved_stock'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('reserved_stock'));
    }
};
