<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->boolean('is_customizable')->default(false)->after('is_active');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->json('customization')->nullable()->after('stock_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn('customization');
        });
        Schema::table('consumables', function (Blueprint $table) {
            $table->dropColumn('is_customizable');
        });
    }
};
