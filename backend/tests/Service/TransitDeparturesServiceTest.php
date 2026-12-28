<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\RealtimeSelection;
use App\Enum\RealtimeProvider;
use App\Exception\EntityNotFoundException;
use App\Service\OutboundHttpFetcher;
use App\Service\OutboundUrlGuard;
use App\Service\SiriDepartureMatcher;
use App\Service\SiriLiteClient;
use App\Service\SiriProfileRegistry;
use App\Service\TransitDeparturesService;
use App\Service\TransitRealtimeService;
use App\Tests\Support\TestSiriProfiles;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class TransitDeparturesServiceTest extends TestCase
{
    private const string GAME = 'game-1';
    private const string STATION = 'S_0.0000_0.0000';

    private string $tilesDir;

    protected function setUp(): void
    {
        $this->tilesDir = sys_get_temp_dir() . '/departures-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->tilesDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->tilesDir);
        parent::tearDown();
    }

    #[Test]
    public function itReturnsTheNextTwoScheduledDeparturesPerRouteAndDirection(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
            $this->departure('1', 14 * 3600, 'T2', 0, 'Alpha'),
            $this->departure('1', 15 * 3600, 'T3', 0, 'Alpha'),
            $this->departure('2', 13 * 3600 + 1800, 'T4', 1, 'Beta'),
            $this->departure('1', 11 * 3600, 'T5', 0, 'Alpha'),
        ]);

        $result = $this->service()->forStation(self::GAME, self::STATION, [], $this->now());

        self::assertSame('Europe/Paris', $result['timezone']);
        self::assertCount(2, $result['groups']);
        self::assertSame('L1', $result['groups'][0]['lineRef']);
        self::assertSame('B22E75', $result['groups'][0]['colour']);
        self::assertCount(2, $result['groups'][0]['departures']);
        self::assertSame(3600, $result['groups'][0]['departures'][0]['inSeconds']);
        self::assertFalse($result['groups'][0]['departures'][0]['realtime']);
        self::assertSame('L2', $result['groups'][1]['lineRef']);
        self::assertCount(1, $result['groups'][1]['departures']);
    }

    #[Test]
    public function itReturnsTheWholeServiceDayWhenAsked(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 11 * 3600, 'T1', 0, 'Alpha'),
            $this->departure('1', 13 * 3600, 'T2', 0, 'Alpha'),
            $this->departure('1', 14 * 3600, 'T3', 0, 'Alpha'),
            $this->departure('1', 15 * 3600, 'T4', 0, 'Alpha'),
            $this->departure('2', 13 * 3600 + 1800, 'T5', 1, 'Beta'),
        ], ['2026-10-18' => ['S1'], '2026-10-17' => ['S1']]);

        $result = $this->service()->forStation(self::GAME, self::STATION, [], $this->now(), fullDay: true);

        self::assertCount(2, $result['groups']);
        self::assertCount(4, $result['groups'][0]['departures']);
        self::assertSame(
            (new \DateTimeImmutable('2026-10-18 11:00:00', new \DateTimeZone('Europe/Paris')))->getTimestamp(),
            $result['groups'][0]['departures'][0]['at'],
        );
        self::assertSame(0, $result['groups'][0]['departures'][0]['inSeconds']);
        self::assertCount(1, $result['groups'][1]['departures']);
        self::assertSame(5400, $result['groups'][1]['departures'][0]['inSeconds']);
    }

    #[Test]
    public function itLabelsAGroupWithItsMostCommonHeadsign(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 11 * 3600, 'T1', 0, 'Borny'),
            $this->departure('1', 13 * 3600, 'T2', 0, 'Hôpital Schuman'),
            $this->departure('1', 14 * 3600, 'T3', 0, 'Hôpital Schuman'),
        ]);

        $result = $this->service()->forStation(self::GAME, self::STATION, [], $this->now(), fullDay: true);

        self::assertSame('Hôpital Schuman', $result['groups'][0]['headsign']);
        self::assertSame('Borny', $result['groups'][0]['departures'][0]['headsign']);
    }

    #[Test]
    public function itIncludesThePreviousServiceDayAfterMidnight(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 25 * 3600, 'T1', 0, 'Alpha'),
        ], ['2026-10-18' => ['S1']]);

        $result = $this->service()->forStation(
            self::GAME,
            self::STATION,
            [],
            new \DateTimeImmutable('2026-10-19 00:30:00', new \DateTimeZone('Europe/Paris')),
        );

        self::assertCount(1, $result['groups']);
        self::assertSame(1800, $result['groups'][0]['departures'][0]['inSeconds']);
    }

    #[Test]
    public function itThrowsWhenTheGameHasNoTimetableIndex(): void
    {
        $this->expectException(EntityNotFoundException::class);
        $this->service()->forStation('missing-game', self::STATION, [], $this->now());
    }

    #[Test]
    public function itReturnsNoGroupsForAStationWithNoDepartureFile(): void
    {
        $this->writeIndex(self::GAME, []);

        $result = $this->service()->forStation(self::GAME, 'unknown-station', [], $this->now());

        self::assertSame([], $result['groups']);
    }

    #[Test]
    public function itUsesARealtimeStopTimeAndReportsTheDelay(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);
        $scheduled = (new \DateTimeImmutable('2026-10-18 13:00:00', new \DateTimeZone('Europe/Paris')))->getTimestamp();
        $realtime = $this->realtimeService(new MockHttpClient(new MockResponse(json_encode([
            'headerTimestamp' => time(),
            'type' => 'trip_update',
            'trips' => [
                'T1' => [
                    'startDate' => '20261018',
                    'stops' => [['stopId' => 'orig-1', 'seq' => 1, 'time' => $scheduled + 120]],
                ],
            ],
        ], JSON_THROW_ON_ERROR))));

        $result = $this->service($realtime)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => RealtimeSelection::fromParts(null, null, 'https://8.8.8.8/rt')],
            $this->now(),
        );

        $departure = $result['groups'][0]['departures'][0];
        self::assertTrue($departure['realtime']);
        self::assertSame(120, $departure['delaySeconds']);
        self::assertSame($scheduled + 120, $departure['at']);
        self::assertTrue($result['groups'][0]['realtime']);
    }

    #[Test]
    public function itFallsBackToTheScheduledTimeWhenTheRealtimeFeedIsStale(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);
        $realtime = $this->realtimeService(new MockHttpClient(new MockResponse(json_encode([
            'headerTimestamp' => time() - 400,
            'type' => 'trip_update',
            'trips' => ['T1' => ['stops' => [['stopId' => 'orig-1', 'seq' => 1, 'time' => 1]]]],
        ], JSON_THROW_ON_ERROR))));

        $result = $this->service($realtime)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => RealtimeSelection::fromParts(null, null, 'https://8.8.8.8/rt')],
            $this->now(),
        );

        self::assertFalse($result['groups'][0]['departures'][0]['realtime']);
        self::assertSame(3600, $result['groups'][0]['departures'][0]['inSeconds']);
    }

    #[Test]
    public function itCachesARealtimeFeedAcrossStationReads(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);
        $calls = 0;
        $realtime = $this->realtimeService(new MockHttpClient(function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse(json_encode([
                'headerTimestamp' => time(),
                'type' => 'trip_update',
                'trips' => [],
            ], JSON_THROW_ON_ERROR));
        }));
        $service = $this->service($realtime);
        $selection = ['source-1' => RealtimeSelection::fromParts(null, null, 'https://8.8.8.8/rt')];

        $service->forStation(self::GAME, self::STATION, $selection, $this->now());
        $service->forStation(self::GAME, self::STATION, $selection, $this->now());

        self::assertSame(1, $calls);
    }

    #[Test]
    public function itFallsBackToTheScheduleWhenTheRealtimeFetchFails(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);
        $realtime = $this->realtimeService(new MockHttpClient(
            static fn (): MockResponse => new MockResponse('', ['http_code' => 503]),
        ));

        $result = $this->service($realtime)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => RealtimeSelection::fromParts(null, null, 'https://8.8.8.8/rt')],
            $this->now(),
        );

        self::assertFalse($result['groups'][0]['departures'][0]['realtime']);
    }

    #[Test]
    public function itUsesASiriStopMonitoringVisit(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);
        $scheduled = (new \DateTimeImmutable('2026-10-18 13:00:00', new \DateTimeZone('Europe/Paris')))->getTimestamp();
        $siri = $this->siriClient(new MockHttpClient(new MockResponse(json_encode([
            'Siri' => [
                'ServiceDelivery' => [
                    'StopMonitoringDelivery' => [[
                        'MonitoredStopVisit' => [[
                            'MonitoredVehicleJourney' => [
                                'LineRef' => ['value' => 'STIF:Line::L1:'],
                                'FramedVehicleJourneyRef' => ['DatedVehicleJourneyRef' => 'T1'],
                                'MonitoredCall' => [
                                    'StopPointRef' => ['value' => 'STIF:StopPoint:Q:orig-1:'],
                                    'AimedDepartureTime' => '2026-10-18T13:00:00+02:00',
                                    'ExpectedDepartureTime' => '2026-10-18T13:04:00+02:00',
                                ],
                            ],
                        ]],
                    ]],
                ],
            ],
        ], JSON_THROW_ON_ERROR))));

        $result = $this->service(siri: $siri)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => new RealtimeSelection(RealtimeProvider::SiriLite->value, 'idfm')],
            $this->now(),
        );

        $departure = $result['groups'][0]['departures'][0];
        self::assertTrue($departure['realtime']);
        self::assertSame(240, $departure['delaySeconds']);
        self::assertSame($scheduled + 240, $departure['at']);
        self::assertTrue($result['groups'][0]['realtime']);
    }

    #[Test]
    public function itListsUntimedVisitsAsLiveTimesFollowedByLaterTimetableTimes(): void
    {
        $this->writeIndex(self::GAME, [
            // Already gone but still in the feed under its own trip ref: it must not tie the line.
            $this->departure('1', 12 * 3600 - 120, 'T0', 0, 'Alpha'),
            // A branch with no live visit keeps its timetable entry.
            $this->departure('1', 12 * 3600 + 180, 'B1', 0, 'Beta'),
            ...array_map(
                fn (int $minute): array => $this->departure('1', 12 * 3600 + $minute * 60, "T{$minute}", 0, 'Alpha'),
                [1, 4, 7, 10, 13, 16, 19],
            ),
        ]);
        $visit = static fn (string $trip, string $time, string $status = 'onTime'): array => [
            'MonitoredVehicleJourney' => [
                'LineRef' => ['value' => 'STIF:Line::L1:'],
                'DestinationName' => ['value' => 'Alpha'],
                'FramedVehicleJourneyRef' => ['DatedVehicleJourneyRef' => "RATP:VehicleJourney::{$trip}:LOC"],
                'MonitoredCall' => [
                    'StopPointRef' => ['value' => 'STIF:StopPoint:Q:orig-1:'],
                    'ExpectedDepartureTime' => "2026-10-18T{$time}+02:00",
                    'DepartureStatus' => $status,
                ],
            ],
        ];
        $siri = $this->siriClient(new MockHttpClient(new MockResponse(json_encode([
            'Siri' => ['ServiceDelivery' => ['StopMonitoringDelivery' => [['MonitoredStopVisit' => [
                $visit('T0', '11:59:00'),
                $visit('a', '12:02:00'),
                $visit('a', '12:02:00'),
                $visit('gone', '12:03:00', 'cancelled'),
                $visit('b', '12:05:00'),
                $visit('c', '12:09:00'),
                $visit('d', '12:15:00'),
            ]]]]],
        ], JSON_THROW_ON_ERROR))));
        $selection = ['source-1' => new RealtimeSelection(RealtimeProvider::SiriLite->value, 'idfm')];

        $result = $this->service(siri: $siri)->forStation(self::GAME, self::STATION, $selection, $this->now());

        $group = $result['groups'][0];
        self::assertTrue($group['liveList']);
        self::assertSame(
            [[120, true], [180, false], [300, true], [540, true], [780, false], [960, false]],
            array_map(static fn (array $d): array => [$d['inSeconds'], $d['realtime']], $group['departures']),
        );
        self::assertSame([0], array_values(array_unique(array_column($group['departures'], 'delaySeconds'))));
    }

    #[Test]
    public function itFallsBackToTheScheduleWhenTheOnlyVisitIsTheWrongDirection(): void
    {
        $this->writeIndex(
            self::GAME,
            [$this->departure('1', 13 * 3600, 'T1', 0, 'Alpha')],
            null,
            [['src' => 0, 'stopId' => 'orig-1'], ['src' => 0, 'stopId' => 'orig-2']],
        );
        $siri = $this->siriClient(new MockHttpClient(new MockResponse(json_encode([
            'Siri' => [
                'ServiceDelivery' => [
                    'StopMonitoringDelivery' => [[
                        'MonitoredStopVisit' => [[
                            'MonitoredVehicleJourney' => [
                                'LineRef' => ['value' => 'STIF:Line::L1:'],
                                'DestinationName' => ['value' => 'Beta'],
                                'MonitoredCall' => [
                                    'StopPointRef' => ['value' => 'STIF:StopPoint:Q:orig-2:'],
                                    'AimedDepartureTime' => '2026-10-18T13:00:00+02:00',
                                    'ExpectedDepartureTime' => '2026-10-18T13:04:00+02:00',
                                ],
                            ],
                        ]],
                    ]],
                ],
            ],
        ], JSON_THROW_ON_ERROR))));

        $result = $this->service(siri: $siri)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => new RealtimeSelection(RealtimeProvider::SiriLite->value, 'idfm')],
            $this->now(),
        );

        $departure = $result['groups'][0]['departures'][0];
        self::assertFalse($departure['realtime']);
        self::assertSame(3600, $departure['inSeconds']);
    }

    #[Test]
    public function itRejectsASignalLessVisitAtAStationWithTwoDirections(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
            $this->departure('1', 13 * 3600, 'T2', 1, 'Beta'),
        ]);
        $siri = $this->siriClient(new MockHttpClient(new MockResponse(json_encode([
            'Siri' => [
                'ServiceDelivery' => [
                    'StopMonitoringDelivery' => [[
                        'MonitoredStopVisit' => [[
                            'MonitoredVehicleJourney' => [
                                'LineRef' => ['value' => 'STIF:Line::L1:'],
                                'MonitoredCall' => [
                                    'StopPointRef' => ['value' => 'STIF:StopPoint:Q:orig-1:'],
                                    'AimedDepartureTime' => '2026-10-18T13:00:00+02:00',
                                    'ExpectedDepartureTime' => '2026-10-18T13:04:00+02:00',
                                ],
                            ],
                        ]],
                    ]],
                ],
            ],
        ], JSON_THROW_ON_ERROR))));

        $result = $this->service(siri: $siri)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => new RealtimeSelection(RealtimeProvider::SiriLite->value, 'idfm')],
            $this->now(),
        );

        self::assertSame(2, \count($result['groups']));
        foreach ($result['groups'] as $group) {
            self::assertFalse($group['realtime']);
            self::assertFalse($group['departures'][0]['realtime']);
        }
    }

    #[Test]
    public function itQueriesTheStationsRealStopCodesNotTheMergedStationId(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);
        $requested = [];
        $siri = $this->siriClient(new MockHttpClient(
            function (string $method, string $url) use (&$requested): MockResponse {
                $requested[] = $url;

                return new MockResponse('{}');
            },
        ));

        $this->service(siri: $siri)->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => new RealtimeSelection(RealtimeProvider::SiriLite->value, 'idfm')],
            $this->now(),
        );

        self::assertNotSame([], $requested);
        self::assertStringContainsString('MonitoringRef=STIF%3AStopPoint%3AQ%3Aorig-1%3A', $requested[0]);
        self::assertStringNotContainsString(rawurlencode(self::STATION), $requested[0]);
    }

    #[Test]
    public function itFallsBackToTheScheduleWhenTheSiriProfileIsUnknown(): void
    {
        $this->writeIndex(self::GAME, [
            $this->departure('1', 13 * 3600, 'T1', 0, 'Alpha'),
        ]);

        $result = $this->service()->forStation(
            self::GAME,
            self::STATION,
            ['source-1' => new RealtimeSelection(RealtimeProvider::SiriLite->value, 'unknown')],
            $this->now(),
        );

        self::assertFalse($result['groups'][0]['departures'][0]['realtime']);
        self::assertSame(3600, $result['groups'][0]['departures'][0]['inSeconds']);
    }

    private function service(
        ?TransitRealtimeService $realtime = null,
        ?SiriLiteClient $siri = null,
    ): TransitDeparturesService {
        return new TransitDeparturesService(
            $this->tilesDir,
            $realtime ?? $this->realtimeService(new MockHttpClient(static fn (): MockResponse => new MockResponse(''))),
            $siri ?? $this->siriClient(new MockHttpClient(static fn (): MockResponse => new MockResponse(''))),
            new SiriDepartureMatcher(),
            new NullLogger(),
        );
    }

    private function siriClient(MockHttpClient $client, ?SiriProfileRegistry $profiles = null): SiriLiteClient
    {
        return new SiriLiteClient(
            new OutboundHttpFetcher($client, new OutboundUrlGuard(), new NullLogger()),
            $profiles ?? TestSiriProfiles::registry(),
            new ArrayAdapter(),
            new NullLogger(),
        );
    }

    private function realtimeService(MockHttpClient $client): TransitRealtimeService
    {
        return new TransitRealtimeService(
            new OutboundHttpFetcher($client, new OutboundUrlGuard(), new NullLogger()),
            new ArrayAdapter(),
            new NullLogger(),
            ['/bin/cat'],
        );
    }

    /** @return array{route: string, service: string, seconds: int, trip: string, direction: int, headsign: string} */
    private function departure(string $route, int $seconds, string $trip, int $direction, string $headsign): array
    {
        return [
            'route' => $route,
            'service' => 'S1',
            'seconds' => $seconds,
            'trip' => $trip,
            'direction' => $direction,
            'headsign' => $headsign,
        ];
    }

    private function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-10-18 12:00:00', new \DateTimeZone('Europe/Paris'));
    }

    /**
     * @param list<array<string, mixed>> $departures
     * @param array<string, list<string>>|null $serviceDays
     * @param list<array{src: int, stopId: string}>|null $stops
     */
    private function writeIndex(
        string $gameUuid,
        array $departures,
        ?array $serviceDays = null,
        ?array $stops = null,
    ): void {
        $dir = $this->tilesDir . '/' . $gameUuid . '/timetable';
        (new Filesystem())->mkdir($dir);
        file_put_contents($dir . '/meta.json', json_encode([
            'timezone' => 'Europe/Paris',
            'sources' => [['uuid' => 'source-1']],
            'routes' => [
                '1' => ['ref' => 'L1', 'name' => 'Line One', 'colour' => 'B22E75'],
                '2' => ['ref' => 'L2', 'name' => 'Line Two', 'colour' => '112233'],
            ],
            'serviceDays' => $serviceDays ?? ['2026-10-18' => ['S1']],
        ], JSON_THROW_ON_ERROR));
        file_put_contents(
            $dir . '/stops.json',
            json_encode(
                [self::STATION => $stops ?? [['src' => 0, 'stopId' => 'orig-1']]],
                JSON_THROW_ON_ERROR,
            ),
        );
        $rows = array_map(static fn (array $row): array => $row + ['src' => 0, 'seq' => 1], $departures);
        file_put_contents(
            $dir . '/' . sha1(self::STATION) . '.json',
            json_encode($rows, JSON_THROW_ON_ERROR),
        );
    }
}
