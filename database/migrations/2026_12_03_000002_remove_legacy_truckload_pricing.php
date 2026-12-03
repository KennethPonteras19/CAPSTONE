<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('consumable_units')) {
            DB::table('consumable_units')->where('code', 'truckload')->delete();
        }

        Schema::table('consumables', function (Blueprint $table): void {
            if (Schema::hasColumn('consumables', 'truck_load_quantity')) {
                $table->dropColumn('truck_load_quantity');
            }
            if (Schema::hasColumn('consumables', 'truck_load_price')) {
                $table->dropColumn('truck_load_price');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consumables', function (Blueprint $table): void {
            if (! Schema::hasColumn('consumables', 'truck_load_price')) {
                $table->decimal('truck_load_price', 12, 2)->nullable()->after('price');
            }
            if (! Schema::hasColumn('consumables', 'truck_load_quantity')) {
                $table->decimal('truck_load_quantity', 12, 3)->nullable()->after('truck_load_price');
            }
        });
    }
};
