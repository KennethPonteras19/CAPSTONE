<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumable_units', function (Blueprint $table): void {
            $table->boolean('is_bulk')->default(false)->after('stock_multiplier');
        });
    }

    public function down(): void
    {
        Schema::table('consumable_units', function (Blueprint $table): void {
            $table->dropColumn('is_bulk');
        });
    }
};
