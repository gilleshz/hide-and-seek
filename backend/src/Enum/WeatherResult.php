<?php

declare(strict_types=1);

namespace App\Enum;

/** The hiders' reading compared with the seekers'. */
enum WeatherResult: string
{
    case Higher = 'higher';
    case Lower = 'lower';
    case Equal = 'equal';
}
