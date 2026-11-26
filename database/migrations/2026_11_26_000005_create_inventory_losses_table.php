<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_losses', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->string('item_type');
            $table->unsignedBigInteger('item_id');
            $table->string('item_name');
            $table->string('unit');
            $table->decimal('quantity', 13, 3)->unsigned();
            $table->string('cause', 500);
            $table->unsignedBigInteger('admin_id');
            $table->string('recorded_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_losses');
    }
};
