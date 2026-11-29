<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class OrderNumber
{
    // Call within the order creation transaction so a failed order releases its number.
    public static function next(CarbonInterface $date): string
    {
        $day = $date->format('Ymd');
        DB::table('order_number_sequences')->insertOrIgnore(['day' => $day, 'last_number' => 0]);

        $sequence = DB::table('order_number_sequences')->where('day', $day);
        $sequence->increment('last_number');

        return sprintf('ORD-%s-%02d', $day, $sequence->value('last_number'));
    }
}
