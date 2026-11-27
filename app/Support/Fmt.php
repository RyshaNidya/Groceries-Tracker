<?php

namespace App\Support;

class Fmt
{
    public static function rupiah(int|float|null $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    /** 1.000 -> "1", 0.75 -> "0,75", 1500 -> "1.500" */
    public static function num(int|float|null $value, int $decimals = 3): string
    {
        $s = number_format((float) $value, $decimals, ',', '.');

        return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    }
}