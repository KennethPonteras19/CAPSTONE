<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('display_number', 32)->nullable()->unique();
        });

        Schema::create('order_number_sequences', function (Blueprint $table) {
            $table->string('day', 8)->primary();
            $table->unsignedBigInteger('last_number');
        });

        $orders = DB::table('orders')->select('id', 'number')->where('number', 'like', 'ORD-%');
        $lastNumber = [];

        foreach ((clone $orders)->lazyById() as $order) {
            if (preg_match('/\AORD-([0-9]{8})-([0-9]{2,})\z/', $order->number, $match)) {
                $lastNumber[$match[1]] = max($lastNumber[$match[1]] ?? 0, (int) $match[2]);
            }
        }

        // Keep the original references for existing payment records and links.
        foreach ($orders->lazyById() as $order) {
            if (preg_match('/\AORD-([0-9]{8})-[0-7][0-9A-HJKMNP-TV-Z]{25}\z/', $order->number, $match)) {
                $day = $match[1];
                $lastNumber[$day] = ($lastNumber[$day] ?? 0) + 1;
                DB::table('orders')->where('id', $order->id)->update([
                    'display_number' => sprintf('ORD-%s-%02d', $day, $lastNumber[$day]),
                ]);
            }
        }

        foreach (array_chunk($lastNumber, 200, true) as $days) {
            DB::table('order_number_sequences')->insert(array_map(
                fn ($day, $number) => ['day' => (string) $day, 'last_number' => $number],
                array_keys($days),
                array_values($days),
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_number_sequences');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['display_number']);
            $table->dropColumn('display_number');
        });
    }
};
