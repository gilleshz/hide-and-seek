<?php

declare(strict_types=1);

namespace App\Enum;

enum CustomRule: string
{
    case CompactThermometer = 'compact_thermometer';
    case ExpertDistances = 'expert_distances';
    case ExpertCategories = 'expert_categories';
    case ExpertNoReward = 'expert_no_reward';
    case ExpertRepeat = 'expert_repeat';
    case ExpertPhotos = 'expert_photos';
    case RandomPhoto = 'random_photo';
    case WeatherQuestions = 'weather_questions';
    case ExpertMatching = 'expert_matching';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @param list<string> $values already validated against values()
     *
     * @return list<self>
     */
    public static function fromValues(array $values): array
    {
        return array_map(self::from(...), array_values(array_unique($values)));
    }
}
