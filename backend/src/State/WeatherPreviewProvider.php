<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\WeatherPreviewResource;
use App\Enum\CustomRule;
use App\Enum\Side;
use App\Enum\WeatherMetric;
use App\Exception\EntityNotFoundException;
use App\Exception\FunctionalException;
use App\Repository\RoundMembershipRepository;
use App\Repository\RoundRepository;
use App\Service\IdentityResolver;
use App\Service\WeatherService;

/**
 * Public weather over the play area only: no player position goes in or comes out.
 *
 * @implements ProviderInterface<WeatherPreviewResource>
 */
final readonly class WeatherPreviewProvider implements ProviderInterface
{
    public function __construct(
        private RoundRepository $rounds,
        private RoundMembershipRepository $memberships,
        private IdentityResolver $identity,
        private WeatherService $weather,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): WeatherPreviewResource
    {
        $roundUuid = $uriVariables['roundUuid'] ?? null;
        $round = is_string($roundUuid) ? $this->rounds->findOneByUuid($roundUuid) : null;
        if ($round === null) {
            throw new EntityNotFoundException(message: 'Round not found.', errorKey: 'round.not_found');
        }

        $membership = $this->memberships->findOneByRoundAndPlayer($round, $this->identity->requirePlayer());
        if ($membership === null || $membership->getSide() !== Side::Seeker) {
            throw new FunctionalException(message: 'Only a seeker may preview questions.', errorKey: 'question_preview.not_seeker');
        }

        $value = $uriVariables['metric'] ?? null;
        $metric = is_string($value) ? WeatherMetric::tryFrom($value) : null;
        if ($metric === null || !$round->getGame()->hasCustomRule(CustomRule::WeatherQuestions)) {
            throw new FunctionalException(
                message: 'This weather metric is not available in this game.',
                errorKey: 'question.weather_metric_unavailable',
            );
        }

        $snapshot = $this->weather->snapshot($round->getGame(), $metric);
        $resource = new WeatherPreviewResource();
        $resource->metric = $metric->value;
        $resource->edition = $round->getGame()->getEdition()->value;
        $resource->south = $snapshot['south'];
        $resource->west = $snapshot['west'];
        $resource->north = $snapshot['north'];
        $resource->east = $snapshot['east'];
        $resource->size = $snapshot['size'];
        $resource->values = $snapshot['values'];

        return $resource;
    }
}
