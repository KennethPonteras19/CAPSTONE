<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'delivery_zone')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('delivery_zone', 100)->nullable()->after('address');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'delivery_zone')) {
            Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('delivery_zone'));
        }
    }
};
