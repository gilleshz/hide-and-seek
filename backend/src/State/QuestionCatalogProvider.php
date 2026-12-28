<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\QuestionCatalogResource;
use App\Entity\AskedQuestion;
use App\Enum\CustomRule;
use App\Exception\EntityNotFoundException;
use App\QuestionCatalog\CatalogCategory;
use App\QuestionCatalog\CatalogDefinition;
use App\QuestionCatalog\QuestionCycle;
use App\Repository\AskedQuestionRepository;
use App\Repository\GameRepository;
use App\Repository\RoundRepository;

/**
 * @implements ProviderInterface<QuestionCatalogResource>
 */
final readonly class QuestionCatalogProvider implements ProviderInterface
{
    public function __construct(
        private GameRepository $games,
        private RoundRepository $rounds,
        private AskedQuestionRepository $askedQuestions,
    ) {
    }

    /** @return list<QuestionCatalogResource> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $gameUuid = $uriVariables['gameUuid'] ?? null;
        if (!is_string($gameUuid)) {
            throw new EntityNotFoundException(message: 'Game not found.', errorKey: 'game.not_found');
        }

        $game = $this->games->findOneByUuid($gameUuid);
        if ($game === null) {
            throw new EntityNotFoundException(message: 'Game not found.', errorKey: 'game.not_found');
        }

        $categories = CatalogDefinition::forGame($game->getSize(), $game->getEdition(), $game->getCustomRules());
        $round = $game->hasCustomRule(CustomRule::ExpertRepeat) ? $this->rounds->findActiveByGame($game) : null;
        $asked = $round === null ? [] : $this->askedQuestions->findByRound($round);

        return array_map(
            fn(CatalogCategory $category) => QuestionCatalogResource::fromCategory(
                $category,
                QuestionCycle::used($category, array_values(array_filter(
                    $asked,
                    fn(AskedQuestion $question): bool => $question->getCategory() === $category->key,
                ))),
            ),
            $categories,
        );
    }
}
