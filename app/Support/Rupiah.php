<?php

namespace App\Support;

class Rupiah
{
    public static function format($nominal): string
    {
        $nilai = round((float) ($nominal ?? 0), 2);

        return number_format(
            $nilai,
            $nilai == floor($nilai) ? 0 : 2,
            ',',
            '.'
        );
    }
}