<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Keep fractional consumable quantities and their selected units on POS lines.
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('consumable_id')->nullable()->after('product_id')
                ->constrained('consumables')->nullOnDelete();
            $table->string('unit', 50)->nullable()->after('name');
            $table->decimal('quantity', 12, 3)->unsigned()->change();
        });

        if (Schema::hasColumn('sales', 'qty')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->decimal('qty', 12, 3)->unsigned()->default(1)->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('consumable_id');
            $table->dropColumn('unit');
            $table->unsignedInteger('quantity')->default(1)->change();
        });

        if (Schema::hasColumn('sales', 'qty')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->unsignedInteger('qty')->default(1)->change();
            });
        }
    }
};
