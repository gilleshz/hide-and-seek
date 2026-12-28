<?php

declare(strict_types=1);

namespace App\Enum;

enum WeatherMetric: string
{
    case Temperature = 'temperature';
    case Humidity = 'humidity';
    case Wind = 'wind';
    case AirQuality = 'air_quality';
    case RainChance = 'rain_chance';

    public function label(): string
    {
        return match ($this) {
            self::Temperature => 'temperature',
            self::Humidity => 'humidity',
            self::Wind => 'wind speed',
            self::AirQuality => 'air quality index',
            self::RainChance => 'chance of rain',
        };
    }

    /** The Open-Meteo "current" variable; the air quality index scale follows the edition. */
    public function variable(Edition $edition): string
    {
        return match ($this) {
            self::Temperature => 'temperature_2m',
            self::Humidity => 'relative_humidity_2m',
            self::Wind => 'wind_speed_10m',
            self::AirQuality => $edition === Edition::Imperial ? 'us_aqi' : 'european_aqi',
            self::RainChance => 'precipitation_probability',
        };
    }

    public function format(int $value, Edition $edition): string
    {
        $imperial = $edition === Edition::Imperial;

        return match ($this) {
            self::Temperature => sprintf('%d %s', $value, $imperial ? '°F' : '°C'),
            self::Humidity, self::RainChance => sprintf('%d%%', $value),
            self::Wind => sprintf('%d %s', $value, $imperial ? 'mph' : 'km/h'),
            self::AirQuality => (string) $value,
        };
    }
}
