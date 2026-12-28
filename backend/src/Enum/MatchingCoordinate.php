<?php

declare(strict_types=1);

namespace App\Enum;

/** "Is your degree of latitude / longitude the same as mine?" */
enum MatchingCoordinate: string
{
    case Latitude = 'latitude';
    case Longitude = 'longitude';

    /**
     * The band holding the value: whole degrees in a Large game, tenths otherwise.
     * Flooring keeps the two hemispheres apart (-0.5 and 0.5 are different bands).
     *
     * @return array{float, float} lower (inclusive) and upper bound
     */
    public static function band(float $degrees, GameSize $size): array
    {
        $perDegree = $size === GameSize::Large ? 1 : 10;
        $index = floor($degrees * $perDegree);

        return [$index / $perDegree, ($index + 1) / $perDegree];
    }

    public function of(float $lat, float $lng): float
    {
        return $this === self::Latitude ? $lat : $lng;
    }
}
