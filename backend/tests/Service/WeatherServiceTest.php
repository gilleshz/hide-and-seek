<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Game;
use App\Enum\Edition;
use App\Enum\GameSize;
use App\Enum\WeatherMetric;
use App\Enum\WeatherResult;
use App\Exception\FunctionalException;
use App\Service\OutboundHttpFetcher;
use App\Service\OutboundUrlGuard;
use App\Service\WeatherService;
use LongitudeOne\Spatial\PHP\Types\Geography\Point;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class WeatherServiceTest extends TestCase
{
    #[Test]
    public function itSamplesAGridAndInterpolatesBothSidesFromIt(): void
    {
        $requested = '';
        $service = $this->service(function (string $method, string $url) use (&$requested): MockResponse {
            $requested = urldecode($url);
            // Temperature rises by one degree per column.
            $locations = array_map(
                static fn(int $i): array => ['current' => ['temperature_2m' => 50 + $i % 10]],
                range(0, 99),
            );

            return new MockResponse((string) json_encode($locations));
        });

        $snapshot = $service->snapshot($this->game(Edition::Imperial), WeatherMetric::Temperature);

        self::assertStringContainsString('latitude=48.0000,48.0000', $requested);
        self::assertStringContainsString('temperature_unit=fahrenheit', $requested);
        self::assertSame(50, $service->valueAt($snapshot, new Point(2.0, 48.0)));
        self::assertSame(59, $service->valueAt($snapshot, new Point(2.9, 48.9)));
        self::assertSame(54, $service->valueAt($snapshot, new Point(2.42, 48.45)));
        self::assertSame(59, $service->valueAt($snapshot, new Point(5.0, 50.0)));
    }

    #[Test]
    public function airQualityUsesItsOwnEndpointAndTheEditionsScale(): void
    {
        $requested = '';
        $service = $this->service(function (string $method, string $url) use (&$requested): MockResponse {
            $requested = urldecode($url);

            return new MockResponse((string) json_encode(array_fill(0, 100, ['current' => ['european_aqi' => 40]])));
        });

        $snapshot = $service->snapshot($this->game(Edition::Metric), WeatherMetric::AirQuality);

        self::assertStringStartsWith('https://air-quality-api.open-meteo.com/', $requested);
        self::assertStringContainsString('current=european_aqi', $requested);
        self::assertSame(40, $service->valueAt($snapshot, new Point(2.4, 48.4)));
    }

    #[Test]
    public function anIncompleteOrFailedResponseIsReportedAsUnavailable(): void
    {
        foreach ([new MockResponse('', ['http_code' => 500]), new MockResponse('[{"current":{}}]')] as $response) {
            try {
                $this->service($response)->snapshot($this->game(Edition::Metric), WeatherMetric::Humidity);
                self::fail('Expected the weather to be unavailable.');
            } catch (FunctionalException $e) {
                self::assertSame('question.weather_unavailable', $e->getErrorKey());
            }
        }
    }

    #[Test]
    public function aSecondReadOfTheSameMetricIsServedFromTheCache(): void
    {
        $calls = 0;
        $service = $this->service(function () use (&$calls): MockResponse {
            $calls++;

            return new MockResponse((string) json_encode(array_fill(0, 100, ['current' => ['wind_speed_10m' => 7]])));
        });
        $game = $this->game(Edition::Metric);

        self::assertSame($service->snapshot($game, WeatherMetric::Wind), $service->snapshot($game, WeatherMetric::Wind));
        self::assertSame(1, $calls);
    }

    #[Test]
    public function theAreaOfAnAnswerCoversEveryPointThatWouldGiveIt(): void
    {
        mt_srand(7);
        $values = array_map(static fn(): float => mt_rand(-40, 40) / 10, range(0, 99));
        $snapshot = ['south' => 48.0, 'west' => 2.0, 'north' => 48.9, 'east' => 2.9, 'size' => 10, 'values' => $values];
        $service = $this->service(new MockResponse(''));
        $areas = [];
        foreach (WeatherResult::cases() as $answer) {
            /** @var array{coordinates: list<array{list<array{float, float}>}>} $area */
            $area = json_decode($service->answerAreaGeoJson($snapshot, 0, $answer), true);
            $areas[$answer->value] = $area['coordinates'];
        }

        for ($i = 0; $i < 3000; $i++) {
            // Reaches past the grid on every side, where the edge reading applies.
            $lng = 1.7 + mt_rand(0, 150000) / 100000;
            $lat = 47.7 + mt_rand(0, 150000) / 100000;
            $answer = match ($service->valueAt($snapshot, new Point($lng, $lat)) <=> 0) {
                1 => WeatherResult::Higher,
                -1 => WeatherResult::Lower,
                default => WeatherResult::Equal,
            };
            $covered = array_filter(
                $areas[$answer->value],
                static fn(array $p): bool => $lng >= $p[0][0][0] && $lng <= $p[0][1][0]
                    && $lat >= $p[0][0][1] && $lat <= $p[0][2][1],
            );
            self::assertNotEmpty($covered, sprintf('%F %F is outside the %s area', $lat, $lng, $answer->value));
        }
    }

    private function service(MockResponse|\Closure $response): WeatherService
    {
        return new WeatherService(
            new OutboundHttpFetcher(new MockHttpClient($response), new OutboundUrlGuard(), new NullLogger()),
            new NullLogger(),
            new ArrayAdapter(),
        );
    }

    private function game(Edition $edition): Game
    {
        $game = new Game('Weather', GameSize::Small, $edition);
        $game->setBoundary(48.0, 2.0, 48.9, 2.9);

        return $game;
    }
}
