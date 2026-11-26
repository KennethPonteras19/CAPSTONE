<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchase_order_items')) {
            Schema::create('purchase_order_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->integer('quantity');
                $table->integer('received_quantity')->default(0);
                $table->decimal('unit_price', 10, 2);
                $table->decimal('subtotal', 10, 2);
                $table->timestamps();
            });
        } elseif (! Schema::hasColumn('purchase_order_items', 'received_quantity')) {
            Schema::table('purchase_order_items', function (Blueprint $table) {
                $table->integer('received_quantity')->default(0)->after('quantity');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('purchase_order_items', 'received_quantity')) {
            Schema::table('purchase_order_items', function (Blueprint $table) {
                $table->dropColumn('received_quantity');
            });
        }
    }
};
