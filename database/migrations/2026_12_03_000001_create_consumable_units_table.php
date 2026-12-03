<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consumable_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consumable_id')->constrained()->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('label', 100);
            $table->decimal('price', 12, 2);
            $table->decimal('stock_multiplier', 18, 6)->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['consumable_id', 'code']);
            $table->index(['consumable_id', 'is_active']);
        });

        DB::table('consumables')->orderBy('id')->each(function (object $consumable): void {
            DB::table('consumable_units')->insert([
                'consumable_id' => $consumable->id,
                'code' => strtolower((string) $consumable->unit),
                'label' => (string) $consumable->unit,
                'price' => $consumable->price,
                'stock_multiplier' => 1,
                'is_active' => 1,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($consumable->truck_load_price !== null && $consumable->truck_load_quantity !== null) {
                DB::table('consumable_units')->insert([
                    'consumable_id' => $consumable->id,
                    'code' => 'truckload',
                    'label' => 'Truckload',
                    'price' => $consumable->truck_load_price,
                    'stock_multiplier' => $consumable->truck_load_quantity,
                    'is_active' => 1,
                    'sort_order' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consumable_units');
    }
};
