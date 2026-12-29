<?php

declare(strict_types=1);

namespace App\Tests\Api;

use ApiPlatform\Test\Client;
use App\Entity\AskedQuestion;
use App\Entity\Feature;
use App\Entity\Game;
use App\Entity\GameGtfsLine;
use App\Entity\GameTransitLine;
use App\Entity\GameTransitStation;
use App\Entity\GtfsSource;
use App\Enum\FeatureType;
use App\Enum\RoundStatus;
use App\Repository\RoundRepository;
use App\Service\OutboundHttpFetcher;
use App\Service\OutboundUrlGuard;
use App\Service\WeatherService;
use Doctrine\ORM\EntityManagerInterface;
use LongitudeOne\Spatial\PHP\Types\Geography\Point;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class AskedQuestionApiTest extends ApiTestCase
{
    #[Test]
    public function aSeekerCanAskAndAHiderCanRevealARadarQuestion(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [$seekerUuid, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [$hiderUuid, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405],
        ]);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'radar',
                'radiusMeters' => 500.0,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame($roundUuid, $asked['roundUuid']);
        self::assertSame('radar', $asked['category']);
        self::assertNull($asked['revealedAt']);
        self::assertNull($asked['radarAnswer']);
        self::assertNotNull($asked['revealDeadlineAt']);
        self::assertEqualsWithDelta(500.0, $asked['radiusMeters'], 0.001);
        self::assertSame(52.52, $asked['seekerLat']);
        self::assertSame(13.405, $asked['seekerLng']);
        self::assertNull($asked['distanceMeters']);
        self::assertNull($asked['startLat']);
        self::assertNull($asked['endLat']);
        self::assertNull($asked['photoTarget']);
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];

        $askMessage = $this->questionMessage($client, $gameUuid, 'question', $questionUuid);
        self::assertSame($seekerUuid, $askMessage['senderUuid']);
        self::assertSame('Are you within 500 m of me?', $askMessage['body']);

        $unrevealed = $client->request('GET', "/api/questions/{$questionUuid}", self::AUTH)->toArray();
        self::assertResponseIsSuccessful();
        self::assertNull($unrevealed['revealedAt']);
        self::assertNull($unrevealed['radarAnswer']);

        $revealed = $client->request('POST', "/api/questions/{$questionUuid}/reveal", $this->headersWithToken($hiderToken))->toArray();

        self::assertResponseIsSuccessful();
        self::assertNotNull($revealed['revealedAt']);
        self::assertTrue($revealed['radarAnswer']);

        $answerMessage = $this->questionMessage($client, $gameUuid, 'answer', $questionUuid);
        self::assertSame($hiderUuid, $answerMessage['senderUuid']);
        self::assertSame('Yes, within range', $answerMessage['body']);
        self::assertSame($askMessage['uuid'], $answerMessage['replyToUuid']);

        $refetched = $client->request('GET', "/api/questions/{$questionUuid}", self::AUTH)->toArray();
        self::assertResponseIsSuccessful();
        self::assertNotNull($refetched['revealedAt']);
        self::assertTrue($refetched['radarAnswer']);
    }

    #[Test]
    public function itListsQuestionsForARoundWithAnswersHiddenUntilRevealed(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [$seekerUuid, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [$hiderUuid, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405],
        ]);

        $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'radar',
                'radiusMeters' => 500.0,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ]);

        $listing = $client->request('GET', "/api/rounds/{$roundUuid}/questions", self::AUTH)->toArray();

        self::assertResponseIsSuccessful();
        $questions = $listing['member'];
        self::assertIsArray($questions);
        self::assertCount(1, $questions);
        self::assertIsArray($questions[0]);
        self::assertSame('radar', $questions[0]['category']);
        self::assertNull($questions[0]['revealedAt']);
        self::assertNull($questions[0]['radarAnswer']);
    }

    #[Test]
    public function itRejectsASecondQuestionWhileOneIsStillOutstanding(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        $this->startSeeking($roundUuid);

        $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'radar',
                'radiusMeters' => 500.0,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ]);

        $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'radar',
                'radiusMeters' => 500.0,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ]);

        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function itRejectsAQuestionWhileTheHidingPeriodIsStillRunning(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        $client->request('POST', "/api/rounds/{$roundUuid}/start", $this->headersWithToken($seekerToken) + ['json' => []]);

        $rejected = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'radar',
                'radiusMeters' => 500.0,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ])->toArray(false);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('question.hiding_period', $rejected['errorKey']);

        $listing = $client->request('GET', "/api/rounds/{$roundUuid}/questions", self::AUTH)->toArray();
        self::assertIsArray($listing['member']);
        self::assertCount(0, $listing['member']);
    }

    #[Test]
    public function aThermometerRunsAsATwoStepFlowWithChatMessages(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [$seekerUuid, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [$hiderUuid, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405],
        ]);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'thermometer',
                'distanceMeters' => 1000.0,
                'startLat' => 52.52,
                'startLng' => 13.405,
            ],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertNull($asked['revealDeadlineAt']);
        self::assertNull($asked['endLat']);
        self::assertSame(52.52, $asked['startLat']);
        self::assertSame(13.405, $asked['startLng']);
        self::assertEqualsWithDelta(1000.0, $asked['distanceMeters'], 0.001);
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];

        $startMessage = $this->questionMessage($client, $gameUuid, 'question_info', $questionUuid);
        self::assertSame($seekerUuid, $startMessage['senderUuid']);
        self::assertSame("I'm starting a 1 km thermometer...", $startMessage['body']);

        $client->request('POST', "/api/questions/{$questionUuid}/reveal", $this->headersWithToken($hiderToken));
        self::assertResponseStatusCodeSame(400);

        $completed = $client->request('POST', "/api/questions/{$questionUuid}/complete", $this->headersWithToken($seekerToken) + [
            'json' => ['endLat' => 52.529, 'endLng' => 13.405],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertNotNull($completed['revealDeadlineAt']);
        self::assertSame(52.529, $completed['endLat']);
        self::assertSame(13.405, $completed['endLng']);

        $completeMessage = $this->questionMessage($client, $gameUuid, 'question', $questionUuid);
        self::assertSame($seekerUuid, $completeMessage['senderUuid']);
        self::assertSame("I've just traveled 1 km. Am I hotter or colder now?", $completeMessage['body']);

        $revealed = $client->request('POST', "/api/questions/{$questionUuid}/reveal", $this->headersWithToken($hiderToken))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('colder', $revealed['thermometerAnswer']);

        $answerMessage = $this->questionMessage($client, $gameUuid, 'answer', $questionUuid);
        self::assertSame($hiderUuid, $answerMessage['senderUuid']);
        self::assertSame('Colder', $answerMessage['body']);
        self::assertSame($completeMessage['uuid'], $answerMessage['replyToUuid']);
    }

    #[Test]
    public function aPhotoQuestionRequiresATargetAndPostsItsAskToChat(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [$seekerUuid, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        $this->startSeeking($roundUuid);

        $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => ['category' => 'photos'],
        ]);
        self::assertResponseStatusCodeSame(400);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => ['category' => 'photos', 'photoTarget' => 'tree'],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('tree', $asked['photoTarget']);
        self::assertNotNull($asked['revealDeadlineAt']);
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];

        $askMessage = $this->questionMessage($client, $gameUuid, 'question', $questionUuid);
        self::assertSame($seekerUuid, $askMessage['senderUuid']);
        self::assertSame('Send me a photo of a tree.', $askMessage['body']);
    }

    #[Test]
    public function aHiderCanCloseAPhotoQuestionWithoutAPhoto(): void
    {
        $client = static::createClient();
        [$roundUuid, $gameUuid, , $seekerToken, $hiderUuid, $hiderToken] = $this->setUpGameWithSides($client);

        $asked = $client->request(
            'POST',
            "/api/rounds/{$roundUuid}/questions",
            $this->headersWithToken($seekerToken) + ['json' => ['category' => 'photos', 'photoTarget' => 'tree']],
        )->toArray();
        self::assertResponseIsSuccessful();
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];

        $closed = $client->request(
            'POST',
            "/api/questions/{$questionUuid}/cannot-answer",
            $this->headersWithToken($hiderToken),
        )->toArray();

        self::assertResponseIsSuccessful();
        self::assertNotNull($closed['revealedAt']);
        self::assertSame('open', $closed['status']);

        $answerMessage = $this->questionMessage($client, $gameUuid, 'answer', $questionUuid);
        self::assertSame($hiderUuid, $answerMessage['senderUuid']);
        self::assertSame('I cannot answer.', $answerMessage['body']);
    }

    #[Test]
    public function cannotAnswerIsRejectedForANonPhotoQuestion(): void
    {
        $client = static::createClient();
        [$roundUuid, , , $seekerToken, , $hiderToken] = $this->setUpGameWithSides($client);

        $asked = $client->request(
            'POST',
            "/api/rounds/{$roundUuid}/questions",
            $this->headersWithToken($seekerToken) + [
                'json' => [
                    'category' => 'radar',
                    'radiusMeters' => 500.0,
                    'seekerLat' => 52.52,
                    'seekerLng' => 13.405,
                ],
            ],
        )->toArray();
        self::assertIsString($asked['uuid']);

        $rejected = $client->request(
            'POST',
            "/api/questions/{$asked['uuid']}/cannot-answer",
            $this->headersWithToken($hiderToken),
        )->toArray(false);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('question.cannot_answer_only_photos', $rejected['errorKey']);
    }

    #[Test]
    public function cancellingAQuestionPostsANoticeAndDeletesTheQuestion(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];

        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        $this->startSeeking($roundUuid);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'radar',
                'radiusMeters' => 500.0,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ])->toArray();
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];
        $askMessage = $this->questionMessage($client, $gameUuid, 'question', $questionUuid);

        $client->request('POST', "/api/questions/{$questionUuid}/cancel", $this->headersWithToken($seekerToken));
        self::assertResponseIsSuccessful();

        $notice = $this->questionMessage($client, $gameUuid, 'system', $questionUuid);
        self::assertSame('Question cancelled.', $notice['body']);
        self::assertNull($notice['senderUuid'] ?? null);
        self::assertSame($askMessage['uuid'], $notice['replyToUuid']);

        $client->request('GET', "/api/questions/{$questionUuid}", self::AUTH);
        self::assertResponseStatusCodeSame(404);

        $listing = $client->request('GET', "/api/rounds/{$roundUuid}/questions", self::AUTH)->toArray();
        self::assertResponseIsSuccessful();
        self::assertSame([], $listing['member']);
    }

    #[Test]
    public function aTransitLineMatchingAutoRevealsFromTheHidersNearestStation(): void
    {
        $client = static::createClient();
        [$roundUuid, $gameUuid, $seekerUuid, $seekerToken, $hiderUuid, $hiderToken] = $this->setUpGameWithSides($client);
        $this->seedTransitLine($gameUuid, 4242, 'S1', 'Airport Line');
        $this->seedTransitStation($gameUuid, 'Airport', 13.405, 52.52, ['S1']);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405],
        ]);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'matching',
                'transitLineOsmId' => '4242',
                'transitLineOsmType' => 'relation',
            ],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('matching', $asked['category']);
        self::assertSame('S1: Airport Line', $asked['transitLineLabel']);
        self::assertNull($asked['matchingAnswer']);
        self::assertNull($asked['featureType']);
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];

        $revealed = $client->request('POST', "/api/questions/{$questionUuid}/reveal", $this->headersWithToken($hiderToken))->toArray();

        self::assertResponseIsSuccessful();
        self::assertTrue($revealed['matchingAnswer']);
        self::assertNotNull($revealed['revealedAt']);

        $answerMessage = $this->questionMessage($client, $gameUuid, 'answer', $questionUuid);
        self::assertSame($hiderUuid, $answerMessage['senderUuid']);
        self::assertSame('Yes, S1: Airport Line stops at my station.', $answerMessage['body']);
    }

    #[Test]
    public function aTransitLineMatchingNamesAFeedSourcedLineByUuid(): void
    {
        $client = static::createClient();
        [$roundUuid, $gameUuid, , $seekerToken, $hiderUuid, $hiderToken] = $this->setUpGameWithSides($client);
        $lineUuid = $this->seedGtfsLine($gameUuid, 'RE 1', 'Basel - Mulhouse');
        $this->seedTransitStation($gameUuid, 'Airport', 13.405, 52.52, ['RE 1']);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405],
        ]);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'matching',
                'transitLineUuid' => $lineUuid,
            ],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('RE 1: Basel - Mulhouse', $asked['transitLineLabel']);
        self::assertNull($asked['featureType']);
        $questionUuid = $asked['uuid'];
        self::assertIsString($questionUuid);

        $revealed = $client->request(
            'POST',
            "/api/questions/{$questionUuid}/reveal",
            $this->headersWithToken($hiderToken),
        )->toArray();

        self::assertResponseIsSuccessful();
        self::assertTrue($revealed['matchingAnswer']);
        $answerMessage = $this->questionMessage($client, $gameUuid, 'answer', $questionUuid);
        self::assertSame($hiderUuid, $answerMessage['senderUuid']);
        self::assertSame('Yes, RE 1: Basel - Mulhouse stops at my station.', $answerMessage['body']);
    }

    #[Test]
    public function aTransitLineMatchingWithAnUnknownLineUuidIsRejected(): void
    {
        $client = static::createClient();
        [$roundUuid, , , $seekerToken] = $this->setUpGameWithSides($client);

        $rejected = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'matching',
                'transitLineUuid' => '11111111-1111-4111-8111-111111111111',
            ],
        ])->toArray(false);

        self::assertResponseStatusCodeSame(400);
        self::assertSame('question.transit_line_not_found', $rejected['errorKey']);
    }

    #[Test]
    public function aSeekerCanAskAStationNameLengthMatchingWhichStoresTheFlag(): void
    {
        $client = static::createClient();
        [$roundUuid, $gameUuid, , $seekerToken] = $this->setUpGameWithSides($client);
        $this->seedStation($gameUuid, 'Alexanderplatz', 13.411, 52.521);

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'matching',
                'stationNameLength' => true,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
            ],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('matching', $asked['category']);
        self::assertNull($asked['matchingAnswer']);
        self::assertIsString($asked['uuid']);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $stored = $em->getRepository(AskedQuestion::class)->findOneBy(['uuid' => $asked['uuid']]);
        self::assertInstanceOf(AskedQuestion::class, $stored);
        self::assertTrue($stored->isStationNameLength());
        self::assertSame(FeatureType::TransitStation, $stored->getFeatureType());
    }

    #[Test]
    public function aSeekerCanAskAndAHiderCanRevealASeaLevelMeasuringQuestion(): void
    {
        $client = static::createClient();
        [$roundUuid, $gameUuid, $seekerUuid, $seekerToken, $hiderUuid, $hiderToken] = $this->setUpGameWithSides($client);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405, 'altitude' => 10.0],
        ]);
        self::assertResponseIsSuccessful();

        $asked = $client->request('POST', "/api/rounds/{$roundUuid}/questions", $this->headersWithToken($seekerToken) + [
            'json' => [
                'category' => 'measuring',
                'seaLevel' => true,
                'seekerLat' => 52.52,
                'seekerLng' => 13.405,
                'seekerAltitude' => 100.0,
            ],
        ])->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('measuring', $asked['category']);
        self::assertTrue($asked['seaLevel']);
        self::assertNull($asked['featureType']);
        self::assertNull($asked['measuringAnswer']);
        self::assertIsString($asked['uuid']);
        $questionUuid = $asked['uuid'];

        $askMessage = $this->questionMessage($client, $gameUuid, 'question', $questionUuid);
        self::assertSame('Are you closer to or further from sea level than I am?', $askMessage['body']);

        $revealed = $client->request('POST', "/api/questions/{$questionUuid}/reveal", $this->headersWithToken($hiderToken))->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame('closer', $revealed['measuringAnswer']);
        self::assertNotNull($revealed['revealedAt']);

        $answerMessage = $this->questionMessage($client, $gameUuid, 'answer', $questionUuid);
        self::assertSame($hiderUuid, $answerMessage['senderUuid']);
        self::assertSame('Closer to sea level', $answerMessage['body']);
    }

    #[Test]
    public function anExpertRepeatGameSpendsAnOptionUntilItsCategoryIsDoneButNotOnAVeto(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => [
                'name' => 'Berlin', 'size' => 'S', 'edition' => 'metric',
                'customRules' => ['expert_distances', 'expert_repeat'],
            ],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];
        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);
        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.52, 'lng' => 13.405],
        ]);
        $ask = fn(float $meters) => $client->request(
            'POST',
            "/api/rounds/{$roundUuid}/questions",
            $this->headersWithToken($seekerToken) + ['json' => [
                'category' => 'thermometer', 'distanceMeters' => $meters, 'startLat' => 52.52, 'startLng' => 13.405,
            ]],
        );
        $spend = function (float $meters) use ($client, $ask, $seekerToken, $hiderToken): void {
            $uuid = $ask($meters)->toArray()['uuid'];
            self::assertIsString($uuid);
            $client->request('POST', "/api/questions/{$uuid}/complete", $this->headersWithToken($seekerToken) + [
                'json' => ['endLat' => 52.62, 'endLng' => 13.405],
            ]);
            $client->request('POST', "/api/questions/{$uuid}/reveal", $this->headersWithToken($hiderToken));
            self::assertResponseIsSuccessful();
        };
        $used = function () use ($client, $gameUuid): array {
            $catalog = $client->request('GET', "/api/games/{$gameUuid}/question-catalog", self::AUTH)->toArray();
            self::assertIsArray($catalog['member']);
            $byKey = array_column($catalog['member'], 'options', 'key');
            self::assertIsArray($byKey['thermometer']);

            self::assertIsArray($byKey['photos']);
            self::assertContains('tree', array_column($byKey['photos'], 'photoTarget'));

            return array_column($byKey['thermometer'], 'used', 'label');
        };

        $spend(3000.0);
        self::assertSame(['3 km' => true, '10 km' => false], $used());

        $ask(3000.0);
        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString(
            'asked_question.already_used',
            (string) $client->getResponse()?->getContent(false),
        );

        $spend(10000.0);
        self::assertSame(['3 km' => false, '10 km' => false], $used());

        $repeated = $ask(3000.0)->toArray();
        self::assertSame(1, $repeated['repeatCount']);
    }

    #[Test]
    public function anImperialDistanceSentInWholeMetresIsAccepted(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Boston', 'size' => 'S', 'edition' => 'imperial'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        self::assertIsString($game['uuid']);
        [, $seekerToken] = $this->joinAndPickSide($client, $game['uuid'], $game['roundUuid'], 'Bob', 'seeker');
        $this->startSeeking($game['roundUuid']);

        $client->request(
            'POST',
            "/api/rounds/{$game['roundUuid']}/questions",
            $this->headersWithToken($seekerToken) + ['json' => [
                'category' => 'radar', 'radiusMeters' => 402, 'seekerLat' => 42.36, 'seekerLng' => -71.06,
            ]],
        );

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function aRandomLocationPhotoHandsOutARelativeTargetThatCanBeGivenUp(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => [
                'name' => 'Berlin', 'size' => 'S', 'edition' => 'metric',
                'customRules' => ['expert_photos', 'random_photo'],
            ],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];
        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);
        $ask = fn(string $target) => $client->request(
            'POST',
            "/api/rounds/{$roundUuid}/questions",
            $this->headersWithToken($seekerToken) + ['json' => ['category' => 'photos', 'photoTarget' => $target]],
        );

        $ask('tree');
        self::assertResponseStatusCodeSame(400);

        $asked = $ask('random_location')->toArray();
        self::assertIsArray($asked['randomTarget']);
        self::assertSame(['bearing', 'distanceMeters', 'facing'], self::sortedKeys($asked['randomTarget']));
        self::assertNull($asked['seekerLat']);
        self::assertIsString($asked['uuid']);

        $client->request(
            'POST',
            "/api/questions/{$asked['uuid']}/cannot-answer",
            $this->headersWithToken($hiderToken),
        );
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function latitudeAndLongitudeMatchingCompareDegreeBandsAndNarrowTheMap(): void
    {
        $client = static::createClient();

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'S', 'edition' => 'metric', 'customRules' => ['expert_matching']],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];
        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);
        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.55, 'lng' => 13.52],
        ]);

        $catalog = $client->request('GET', "/api/games/{$gameUuid}/question-catalog", self::AUTH)->toArray();
        self::assertIsArray($catalog['member']);
        $byKey = array_column($catalog['member'], 'options', 'key');
        self::assertIsArray($byKey['matching']);
        self::assertContains('latitude', array_column($byKey['matching'], 'coordinate'));
        self::assertContains('major_city', array_column($byKey['matching'], 'featureType'));

        foreach (['latitude' => true, 'longitude' => false] as $coordinate => $same) {
            $asked = $client->request(
                'POST',
                "/api/rounds/{$roundUuid}/questions",
                $this->headersWithToken($seekerToken) + ['json' => [
                    'category' => 'matching', 'coordinate' => $coordinate, 'seekerLat' => 52.52, 'seekerLng' => 13.405,
                ]],
            )->toArray();
            self::assertSame($coordinate, $asked['coordinate']);
            self::assertIsString($asked['uuid']);
            $revealed = $client->request(
                'POST',
                "/api/questions/{$asked['uuid']}/reveal",
                $this->headersWithToken($hiderToken),
            )->toArray();
            self::assertSame($same, $revealed['matchingAnswer']);
        }

        $ask = $this->questionMessage($client, $gameUuid, 'question', (string) $asked['uuid']);
        self::assertSame('question.matching.ask_longitude_east', $ask['bodyKey']);
        self::assertSame(['value' => '13.4°'], $ask['bodyArgs']);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        // Both constraints keep the hider: same latitude band, different longitude band.
        self::assertSame(2, $em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM possible_area_constraints c JOIN rounds r ON r.id = c.round_id
             WHERE r.uuid = :round AND ST_Intersects(c.geometry::geography, ST_GeogFromText(\'POINT(13.52 52.55)\'))',
            ['round' => $roundUuid],
        ));
    }

    #[Test]
    public function aWeatherQuestionComparesBothSidesWithoutEverShowingTheHidersReading(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        // Temperature rises by one degree per grid row, south to north.
        $locations = array_map(
            static fn(int $i): array => ['current' => ['temperature_2m' => 10 + intdiv($i, 10)]],
            range(0, 99),
        );
        self::getContainer()->set(WeatherService::class, new WeatherService(
            new OutboundHttpFetcher(
                new MockHttpClient(new MockResponse((string) json_encode($locations))),
                new OutboundUrlGuard(),
                new NullLogger(),
            ),
            new NullLogger(),
            new ArrayAdapter(),
        ));

        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => [
                'name' => 'Berlin', 'size' => 'S', 'edition' => 'metric',
                'customRules' => ['weather_questions'],
            ],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        $roundUuid = $game['roundUuid'];
        self::assertIsString($game['uuid']);
        $gameUuid = $game['uuid'];
        [, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $entity = $em->getRepository(Game::class)->findOneBy(['uuid' => $gameUuid]);
        self::assertInstanceOf(Game::class, $entity);
        $entity->setBoundary(52.0, 13.0, 52.9, 13.9);
        $em->flush();

        $previewUrl = "/api/rounds/{$roundUuid}/weather-preview/temperature";
        $preview = $client->request('GET', $previewUrl, $this->headersWithToken($seekerToken))->toArray();
        self::assertSame(10, $preview['size']);
        self::assertIsArray($preview['values']);
        self::assertCount(100, $preview['values']);
        $client->request('GET', $previewUrl, $this->headersWithToken($hiderToken));
        self::assertResponseStatusCodeSame(400);

        $asked = $client->request(
            'POST',
            "/api/rounds/{$roundUuid}/questions",
            $this->headersWithToken($seekerToken) + ['json' => [
                'category' => 'weather', 'weatherMetric' => 'temperature', 'seekerLat' => 52.2, 'seekerLng' => 13.4,
            ]],
        )->toArray();
        self::assertSame(12, $asked['weatherSeekerValue']);
        self::assertNull($asked['weatherAnswer']);
        self::assertIsString($asked['uuid']);
        $ask = $this->questionMessage($client, $gameUuid, 'question', $asked['uuid']);
        self::assertSame('question.weather.ask.temperature', $ask['bodyKey']);

        $client->request('POST', "/api/rounds/{$roundUuid}/location", $this->headersWithToken($hiderToken) + [
            'json' => ['lat' => 52.7, 'lng' => 13.4],
        ]);
        $revealed = $client->request(
            'POST',
            "/api/questions/{$asked['uuid']}/reveal",
            $this->headersWithToken($hiderToken) + ['json' => new \stdClass()],
        )->toArray();

        self::assertSame('higher', $revealed['weatherAnswer']);
        self::assertSame(12, $revealed['weatherSeekerValue']);
        self::assertNotContains(17, $revealed);
        $answer = $this->questionMessage($client, $gameUuid, 'answer', $asked['uuid']);
        self::assertSame('question.answer.weather_higher', $answer['bodyKey']);

        // "Higher than 12" rules out the south of the grid and keeps the hiders' latitude.
        $covers = $em->getConnection()->fetchAssociative(
            'SELECT ST_Covers(geometry::geometry, ST_SetSRID(ST_MakePoint(13.4, 52.7), 4326)) AS hider,
                    ST_Covers(geometry::geometry, ST_SetSRID(ST_MakePoint(13.4, 52.1), 4326)) AS south
             FROM possible_area_constraints WHERE label_key = :key',
            ['key' => 'constraint.weather'],
        );
        self::assertSame(['hider' => true, 'south' => false], $covers);
    }

    /**
     * @param array<mixed> $values
     *
     * @return list<array-key>
     */
    private static function sortedKeys(array $values): array
    {
        $keys = array_keys($values);
        sort($keys);

        return $keys;
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}
     */
    private function setUpGameWithSides(Client $client): array
    {
        $game = $client->request('POST', '/api/games', self::AUTH + [
            'json' => ['name' => 'Berlin', 'size' => 'M', 'edition' => 'metric'],
        ])->toArray();
        self::assertIsString($game['roundUuid']);
        self::assertIsString($game['uuid']);
        $roundUuid = $game['roundUuid'];
        $gameUuid = $game['uuid'];

        [$seekerUuid, $seekerToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Bob', 'seeker');
        [$hiderUuid, $hiderToken] = $this->joinAndPickSide($client, $gameUuid, $roundUuid, 'Alice', 'hider');
        $this->startSeeking($roundUuid);

        return [$roundUuid, $gameUuid, $seekerUuid, $seekerToken, $hiderUuid, $hiderToken];
    }

    /** Asking is a seeking-phase action, so the round has to be past its hiding period. */
    private function startSeeking(string $roundUuid): void
    {
        /** @var RoundRepository $rounds */
        $rounds = self::getContainer()->get(RoundRepository::class);
        $round = $rounds->findOneByUuid($roundUuid);
        self::assertNotNull($round);
        $round->setStatus(RoundStatus::Seeking)->setHidingPeriodEndsAt(new \DateTimeImmutable('-1 minute'));
        $rounds->save($round);
    }

    private function seedTransitLine(string $gameUuid, int $osmId, string $ref, string $name): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $game = $em->getRepository(Game::class)->findOneBy(['uuid' => $gameUuid]);
        self::assertInstanceOf(Game::class, $game);

        $em->persist(new GameTransitLine($game, 'relation', $osmId, $ref, $name, 'subway', 'BVG', null, null));
        $em->flush();
    }

    private function seedGtfsLine(string $gameUuid, string $ref, string $name): string
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $game = $em->getRepository(Game::class)->findOneBy(['uuid' => $gameUuid]);
        self::assertInstanceOf(Game::class, $game);

        $source = new GtfsSource('feed', '/tmp/feed.zip');
        $source->setGame($game);
        $em->persist($source);
        $line = new GameGtfsLine($game, $source, 'route-1', $ref, $name, 'train', 'SBB', null, null);
        $em->persist($line);
        $em->flush();

        return $line->getUuid();
    }

    private function seedStation(string $gameUuid, string $name, float $lng, float $lat): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $game = $em->getRepository(Game::class)->findOneBy(['uuid' => $gameUuid]);
        self::assertInstanceOf(Game::class, $game);

        $game->setBoundary(52.4, 13.3, 52.6, 13.5);
        $em->persist(new Feature($game, FeatureType::TransitStation, $name, new Point($lng, $lat)));
        $em->flush();
    }

    /** @param list<string> $lineRefs */
    private function seedTransitStation(string $gameUuid, string $name, float $lng, float $lat, array $lineRefs): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $game = $em->getRepository(Game::class)->findOneBy(['uuid' => $gameUuid]);
        self::assertInstanceOf(Game::class, $game);

        $game->setBoundary(52.4, 13.3, 52.6, 13.5);
        $em->persist(new GameTransitStation($game, 'node/1', $name, new Point($lng, $lat), $lineRefs));
        $em->flush();
    }

    /**
     * @return array<mixed>
     */
    private function questionMessage(Client $client, string $gameUuid, string $type, string $questionUuid): array
    {
        $chat = $client->request('GET', "/api/games/{$gameUuid}/chat", self::AUTH)->toArray();
        self::assertResponseIsSuccessful();
        self::assertIsArray($chat['member']);
        foreach ($chat['member'] as $message) {
            self::assertIsArray($message);
            if (($message['type'] ?? null) === $type && ($message['questionUuid'] ?? null) === $questionUuid) {
                return $message;
            }
        }

        self::fail(sprintf('No chat message of type %s for question %s.', $type, $questionUuid));
    }
}
