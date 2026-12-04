<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumable_units', function (Blueprint $table): void {
            $table->string('calculation_type', 50)->nullable()->after('stock_multiplier');
            $table->json('calculation_fields')->nullable()->after('calculation_type');
            $table->json('calculation_defaults')->nullable()->after('calculation_fields');
        });
    }

    public function down(): void
    {
        Schema::table('consumable_units', function (Blueprint $table): void {
            $table->dropColumn(['calculation_type', 'calculation_fields', 'calculation_defaults']);
        });
    }
};
