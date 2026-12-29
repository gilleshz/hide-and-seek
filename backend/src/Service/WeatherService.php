<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Game;
use App\Enum\Edition;
use App\Enum\WeatherMetric;
use App\Enum\WeatherResult;
use App\Exception\FunctionalException;
use LongitudeOne\Spatial\PHP\Types\Geography\Point;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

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
    // Open-Meteo refreshes "current" about this often; one call costs 100 of the free daily quota.
    private const int CACHE_SECONDS = 900;
    /** Sub-cells per grid cell and axis when an answer is turned into an area. */
    private const int SUBDIVISIONS = 16;

    public function __construct(
        private OutboundHttpFetcher $fetcher,
        private LoggerInterface $logger,
        private CacheInterface $cache,
    ) {
    }

    /**
     * The preview and the question that follows it read the same cached values.
     *
     * @return WeatherSnapshot
     */
    public function snapshot(Game $game, WeatherMetric $metric): array
    {
        return $this->cache->get(
            sprintf('weather.%s.%s', $game->getUuid(), $metric->value),
            function (ItemInterface $item) use ($game, $metric): array {
                $item->expiresAfter(self::CACHE_SECONDS);

                return $this->fetch($game, $metric);
            },
        );
    }

    /** @return WeatherSnapshot */
    private function fetch(Game $game, WeatherMetric $metric): array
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
        return (int) round($this->interpolate($snapshot, (float) $point->getLatitude(), (float) $point->getLongitude()));
    }

    /** @param WeatherSnapshot $snapshot */
    private function interpolate(array $snapshot, float $lat, float $lng): float
    {
        $size = $snapshot['size'];
        $axis = static function (float $value, float $min, float $max) use ($size): array {
            $position = $max > $min ? ($value - $min) / ($max - $min) * ($size - 1) : 0.0;
            $position = max(0.0, min((float) ($size - 1), $position));
            $low = min((int) $position, $size - 2);

            return [$low, $position - $low];
        };
        [$row, $dy] = $axis($lat, $snapshot['south'], $snapshot['north']);
        [$col, $dx] = $axis($lng, $snapshot['west'], $snapshot['east']);
        $at = static fn(int $r, int $c): float => $snapshot['values'][$r * $size + $c];

        return $at($row, $col) * (1 - $dy) * (1 - $dx)
            + $at($row, $col + 1) * (1 - $dy) * $dx
            + $at($row + 1, $col) * $dy * (1 - $dx)
            + $at($row + 1, $col + 1) * $dy * $dx;
    }

    /**
     * The area an answer leaves possible, as a MultiPolygon of small rectangles. Bilinear values
     * peak and bottom out at a rectangle's corners, so keeping every rectangle whose corner range
     * meets the answer can never drop a point {@see valueAt()} would give that answer.
     *
     * @param WeatherSnapshot $snapshot
     */
    public function answerAreaGeoJson(array $snapshot, int $seekerValue, WeatherResult $answer): string
    {
        // Rounding moves each boundary half a unit; the epsilon keeps ties on the generous side.
        $half = 0.5 + 1e-6;
        [$min, $max] = match ($answer) {
            WeatherResult::Higher => [$seekerValue + 1 - $half, INF],
            WeatherResult::Lower => [-INF, $seekerValue - 1 + $half],
            WeatherResult::Equal => [$seekerValue - $half, $seekerValue + $half],
        };

        $lats = $this->samples($snapshot['south'], $snapshot['north'], $snapshot['size']);
        $lngs = $this->samples($snapshot['west'], $snapshot['east'], $snapshot['size']);
        $corners = [];
        foreach ($lats as $row => $lat) {
            foreach ($lngs as $col => $lng) {
                $corners[$row][$col] = $this->interpolate($snapshot, $lat, $lng);
            }
        }

        $polygons = [];
        for ($row = 0; $row < count($lats) - 1; $row++) {
            $start = null;
            for ($col = 0; $col < count($lngs); $col++) {
                $kept = false;
                if ($col < count($lngs) - 1) {
                    $cell = [
                        $corners[$row][$col], $corners[$row][$col + 1],
                        $corners[$row + 1][$col], $corners[$row + 1][$col + 1],
                    ];
                    $kept = max($cell) >= $min && min($cell) <= $max;
                }
                if ($kept) {
                    $start ??= $col;
                    continue;
                }
                if ($start !== null) {
                    [$w, $e, $s, $n] = [$lngs[$start], $lngs[$col], $lats[$row], $lats[$row + 1]];
                    $polygons[] = [[[$w, $s], [$e, $s], [$e, $n], [$w, $n], [$w, $s]]];
                    $start = null;
                }
            }
        }

        return json_encode(['type' => 'MultiPolygon', 'coordinates' => $polygons], JSON_THROW_ON_ERROR);
    }

    /**
     * Sub-cell edges along one axis, plus one far edge each side: outside the grid the reading is
     * the edge's, so those outer cells carry it outwards.
     *
     * @return list<float>
     */
    private function samples(float $min, float $max, int $size): array
    {
        $margin = max($max - $min, 0.5);
        $steps = ($size - 1) * self::SUBDIVISIONS;
        $samples = [$min - $margin];
        for ($i = 0; $i <= $steps; $i++) {
            $samples[] = $min + ($max - $min) * $i / $steps;
        }
        $samples[] = $max + $margin;

        return $samples;
    }

    private function unavailable(): FunctionalException
    {
        return new FunctionalException(
            message: 'Weather data is not available right now. Try again or ask another question.',
            errorKey: 'question.weather_unavailable',
        );
    }
}
