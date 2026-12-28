<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Enum\Edition;
use App\Enum\WeatherMetric;
use App\Exception\FunctionalException;
use LongitudeOne\Spatial\PHP\Types\Geography\Point;
use Psr\Log\LoggerInterface;

/**
 * Open-Meteo readings (keyless, non-commercial use) sampled on a grid over the play area, so that
 * both sides are read from one snapshot and no player position ever leaves the server.
 *
 * @phpstan-type WeatherSnapshot array{
 *     south: float, west: float, north: float, east: float, size: int, values: list<float>
 * }
 */
final readonly class WeatherService
{
    // ponytail: fixed grid, coarser than the forecast model on very large areas; raise if that shows.
    private const int GRID_SIZE = 10;
    private const string FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';
    private const string AIR_QUALITY_URL = 'https://air-quality-api.open-meteo.com/v1/air-quality';

    public function __construct(
        private OutboundHttpFetcher $fetcher,
        private LoggerInterface $logger,
    ) {
    }

    /** @return WeatherSnapshot */
    public function snapshot(Game $game, WeatherMetric $metric): array
    {
        $south = $game->getBoundarySwLat();
        $west = $game->getBoundarySwLng();
        $north = $game->getBoundaryNeLat();
        $east = $game->getBoundaryNeLng();
        if ($south === null || $west === null || $north === null || $east === null) {
            throw $this->unavailable();
        }

        $lats = [];
        $lngs = [];
        for ($row = 0; $row < self::GRID_SIZE; $row++) {
            for ($col = 0; $col < self::GRID_SIZE; $col++) {
                $lats[] = sprintf('%.4F', $south + ($north - $south) * $row / (self::GRID_SIZE - 1));
                $lngs[] = sprintf('%.4F', $west + ($east - $west) * $col / (self::GRID_SIZE - 1));
            }
        }

        $edition = $game->getEdition();
        $variable = $metric->variable($edition);
        $query = [
            'latitude' => implode(',', $lats),
            'longitude' => implode(',', $lngs),
            'current' => $variable,
        ];
        if ($edition === Edition::Imperial) {
            $query += ['temperature_unit' => 'fahrenheit', 'wind_speed_unit' => 'mph'];
        }
        $base = $metric === WeatherMetric::AirQuality ? self::AIR_QUALITY_URL : self::FORECAST_URL;

        try {
            $body = $this->fetcher->fetchToString($base . '?' . http_build_query($query), 1_000_000, 10.0, 15.0);
            $locations = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            $values = [];
            foreach (is_array($locations) ? $locations : [] as $location) {
                $current = is_array($location) ? ($location['current'] ?? null) : null;
                $value = is_array($current) ? ($current[$variable] ?? null) : null;
                if (!is_int($value) && !is_float($value)) {
                    throw new \UnexpectedValueException('Weather reading is missing.');
                }
                $values[] = (float) $value;
            }
            if (count($values) !== count($lats)) {
                throw new \UnexpectedValueException('Weather response does not cover the grid.');
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Weather fetch failed: {error}', ['error' => $e->getMessage()]);

            throw $this->unavailable();
        }

        return [
            'south' => $south,
            'west' => $west,
            'north' => $north,
            'east' => $east,
            'size' => self::GRID_SIZE,
            'values' => $values,
        ];
    }

    /**
     * Bilinear reading rounded to what players are shown; points outside the grid take its edge.
     *
     * @param WeatherSnapshot $snapshot
     */
    public function valueAt(array $snapshot, Point $point): int
    {
        $size = $snapshot['size'];
        $axis = static function (float $value, float $min, float $max) use ($size): array {
            $position = $max > $min ? ($value - $min) / ($max - $min) * ($size - 1) : 0.0;
            $position = max(0.0, min((float) ($size - 1), $position));
            $low = min((int) $position, $size - 2);

            return [$low, $position - $low];
        };
        [$row, $dy] = $axis((float) $point->getLatitude(), $snapshot['south'], $snapshot['north']);
        [$col, $dx] = $axis((float) $point->getLongitude(), $snapshot['west'], $snapshot['east']);
        $at = static fn(int $r, int $c): float => $snapshot['values'][$r * $size + $c];

        return (int) round(
            $at($row, $col) * (1 - $dy) * (1 - $dx)
            + $at($row, $col + 1) * (1 - $dy) * $dx
            + $at($row + 1, $col) * $dy * (1 - $dx)
            + $at($row + 1, $col + 1) * $dy * $dx,
        );
    }

    private function unavailable(): FunctionalException
    {
        return new FunctionalException(
            message: 'Weather data is not available right now. Try again or ask another question.',
            errorKey: 'question.weather_unavailable',
        );
    }
}
