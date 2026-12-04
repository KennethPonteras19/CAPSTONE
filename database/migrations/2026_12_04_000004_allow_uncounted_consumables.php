<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consumables', function (Blueprint $table) {
            $table->decimal('stock', 12, 3)->nullable()->default(0)->change();
        });
    }

    public function down(): void
    {
        DB::table('consumables')->whereNull('stock')->update(['stock' => 0]);
        Schema::table('consumables', function (Blueprint $table) {
            $table->decimal('stock', 12, 3)->default(0)->change();
        });
    }
};
