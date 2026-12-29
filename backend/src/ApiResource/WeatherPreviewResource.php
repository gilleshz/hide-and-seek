<?php

declare(strict_types=1);

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use App\Entity\Round;
use App\Serializer\Group;
use App\State\WeatherPreviewProvider;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'WeatherPreview',
    operations: [
        new Get(
            uriTemplate: '/rounds/{roundUuid}/weather-preview/{metric}',
            uriVariables: [
                'roundUuid' => new Link(fromClass: Round::class, identifiers: ['uuid']),
                'metric' => new Link(fromClass: self::class, identifiers: ['metric']),
            ],
            provider: WeatherPreviewProvider::class,
        ),
    ],
    normalizationContext: ['groups' => [Group::WEATHER_PREVIEW_READ]],
)]
final class WeatherPreviewResource
{
    #[ApiProperty(identifier: true)]
    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public string $metric = '';

    /** Which units, and which air quality index, the values are in. */
    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public string $edition = '';

    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public float $south = 0.0;

    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public float $west = 0.0;

    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public float $north = 0.0;

    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public float $east = 0.0;

    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public int $size = 0;

    /** @var list<float> row by row, south to north, each row west to east */
    #[Groups([Group::WEATHER_PREVIEW_READ])]
    public array $values = [];
}
