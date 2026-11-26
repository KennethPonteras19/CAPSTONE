<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_cart_imports', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->uuid('draft_id');
            $table->boolean('adjusted');
            $table->primary(['customer_id', 'draft_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_cart_imports');
    }
};
