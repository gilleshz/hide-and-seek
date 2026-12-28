<?php

declare(strict_types=1);

namespace App\QuestionCatalog;

use App\Entity\AskedQuestion;
use App\Enum\QuestionCategory;
use App\Enum\QuestionStatus;

/** Which options of a category are spent: none can be asked again until all of them have been. */
final class QuestionCycle
{
    /**
     * @param list<AskedQuestion> $history the round's questions of this category, oldest first
     *
     * @return array<int, true> keyed by option index
     */
    public static function used(CatalogCategory $category, array $history): array
    {
        $used = [];
        foreach ($history as $question) {
            // A vetoed or randomized question was never answered.
            if (in_array($question->getStatus(), [QuestionStatus::Vetoed, QuestionStatus::Randomized], true)) {
                continue;
            }
            foreach ($category->options as $index => $option) {
                if (self::matches($option, $question)) {
                    $used[$index] = true;
                }
            }
            if (count($used) === count($category->options)) {
                $used = [];
            }
        }

        return $used;
    }

    public static function matches(CatalogOption $option, AskedQuestion $question): bool
    {
        if ($option->custom) {
            return $question->isCustomRadius();
        }

        $meters = match ($question->getCategory()) {
            QuestionCategory::Radar => $question->getRadiusMeters(),
            QuestionCategory::Thermometer => $question->getDistanceMeters(),
            QuestionCategory::Tentacles => $question->getWithinMeters(),
            default => null,
        };
        $sameMeters = $option->meters === null || $meters === null
            ? $option->meters === $meters
            : abs($option->meters - $meters) <= 0.5;

        return $sameMeters
            && $option->featureType === $question->getFeatureType()
            && $option->photoTarget === $question->getPhotoTarget()
            && $option->seaLevel === $question->isSeaLevel()
            && $option->coordinate === $question->getCoordinate()
            && $option->weatherMetric === $question->getWeatherMetric();
    }
}
