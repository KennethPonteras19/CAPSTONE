<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The old evaluation middleware created these credential-free accounts.
        DB::table('customers')
            ->where('name', 'Evaluation Visitor')
            ->whereNull(['username', 'email', 'password'])
            ->delete();
    }

    public function down(): void
    {
        // Deleted visitor data can only be restored from a backup.
    }
};
