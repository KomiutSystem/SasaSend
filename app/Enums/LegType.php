<?php

namespace App\Enums;

enum LegType: string
{
    case Rider  = 'rider';
    case Matatu = 'matatu';
    case Bus    = 'bus';

    /** @return string[] */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
