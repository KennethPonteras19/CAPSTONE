<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->string('calculation_type')->default('manual')->after('price');
            $table->decimal('calculation_divisor', 12, 3)->nullable()->after('calculation_type');
            $table->string('calculation_output_unit')->nullable()->after('calculation_divisor');
        });
    }

    public function down(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->dropColumn(['calculation_type', 'calculation_divisor', 'calculation_output_unit']);
        });
    }
};
