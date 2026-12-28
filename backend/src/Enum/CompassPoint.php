<?php

declare(strict_types=1);

namespace App\Enum;

enum CompassPoint: string
{
    case North = 'N';
    case NorthEast = 'NE';
    case East = 'E';
    case SouthEast = 'SE';
    case South = 'S';
    case SouthWest = 'SW';
    case West = 'W';
    case NorthWest = 'NW';
}
