<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['admins', 'staffs', 'customers', 'superadmin'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            // MySQL can keep completed changes if a later ALTER fails.
            if (! Schema::hasColumn($name, 'recovery_phone')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->string('recovery_phone', 16)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'recovery_phone')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropColumn('recovery_phone');
                });
            }
        }
    }
};
