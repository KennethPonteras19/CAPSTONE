<?php

namespace App\Support;

class RecoveryPhone
{
    public static function normalize(string $number): ?string
    {
        $number = preg_replace('/[ ().-]/', '', $number);

        if (preg_match('/^0?(9[0-9]{9})$/D', $number, $matches)) {
            return '+63'.$matches[1];
        }

        if (preg_match('/^639[0-9]{9}$/D', $number)) {
            return '+'.$number;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $number) ? $number : null;
    }
}
