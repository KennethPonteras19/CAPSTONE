<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumables', function (Blueprint $table): void {
            $table->json('calculation_fields')->nullable()->after('calculation_output_unit');
            $table->json('calculation_defaults')->nullable()->after('calculation_fields');
        });
    }

    public function down(): void
    {
        Schema::table('consumables', function (Blueprint $table): void {
            $table->dropColumn(['calculation_fields', 'calculation_defaults']);
        });
    }
};
