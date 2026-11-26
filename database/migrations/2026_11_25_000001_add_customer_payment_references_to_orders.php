<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dateTime('payment_reference_due_at')->nullable();
            $table->string('customer_payment_reference', 100)->nullable();
            $table->dateTime('payment_reference_submitted_at')->nullable();
            $table->dateTime('payment_reference_expired_at')->nullable();
            $table->index(['status', 'payment_reference_due_at'], 'orders_payment_reference_expiry');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_payment_reference_expiry');
            $table->dropColumn(['payment_reference_due_at', 'customer_payment_reference', 'payment_reference_submitted_at', 'payment_reference_expired_at']);
        });
    }
};
