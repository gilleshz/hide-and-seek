<?php

declare(strict_types=1);

namespace App\Tests\QuestionCatalog;

use App\Enum\CustomRule;
use App\Enum\Edition;
use App\Enum\FeatureType;
use App\Enum\GameSize;
use App\Enum\QuestionCategory;
use App\QuestionCatalog\CatalogCategory;
use App\QuestionCatalog\CatalogDefinition;
use App\QuestionCatalog\CatalogOption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogDefinition::class)]
final class CatalogDefinitionTest extends TestCase
{
    #[Test]
    public function matchingExposesATransitLineOptionFlaggedAsTransitLine(): void
    {
        $transitLine = null;
        foreach (self::category(QuestionCategory::Matching)->options as $option) {
            if ($option->transitLine) {
                $transitLine = $option;
                break;
            }
        }

        self::assertInstanceOf(CatalogOption::class, $transitLine);
        self::assertSame('Transit Line', $transitLine->label);
        self::assertNull($transitLine->featureType);
    }

    #[Test]
    public function matchingExposesAStationNameLengthOption(): void
    {
        $stationNameLength = null;
        foreach (self::category(QuestionCategory::Matching)->options as $option) {
            if ($option->stationNameLength) {
                $stationNameLength = $option;
                break;
            }
        }

        self::assertInstanceOf(CatalogOption::class, $stationNameLength);
        self::assertSame("Station's Name Length", $stationNameLength->label);
        self::assertSame(FeatureType::TransitStation, $stationNameLength->featureType);
        self::assertTrue($stationNameLength->stationNameLength);
    }

    #[Test]
    public function theTransitLineOptionFollowsCommercialAirport(): void
    {
        $options = self::category(QuestionCategory::Matching)->options;

        self::assertSame(FeatureType::CommercialAirport, $options[0]->featureType);
        self::assertTrue($options[1]->transitLine);
    }

    #[Test]
    public function matchingOffersRailStationButOmitsTransitStation(): void
    {
        $features = self::featureTypes(QuestionCategory::Matching);

        self::assertNotContains(FeatureType::TransitStation, $features);
        self::assertContains(FeatureType::RailStation, $features);
        self::assertContains(FeatureType::AdminBoundary1st, $features);
        self::assertContains(FeatureType::AdminBoundary2nd, $features);
        self::assertContains(FeatureType::AdminBoundary3rd, $features);
        self::assertContains(FeatureType::AdminBoundary4th, $features);
        self::assertContains(FeatureType::CommercialAirport, $features);
    }

    #[Test]
    public function measuringExposesASeaLevelOption(): void
    {
        $seaLevel = null;
        foreach (self::category(QuestionCategory::Measuring)->options as $option) {
            if ($option->seaLevel) {
                $seaLevel = $option;
                break;
            }
        }

        self::assertInstanceOf(CatalogOption::class, $seaLevel);
        self::assertSame('Sea Level', $seaLevel->label);
        self::assertNull($seaLevel->featureType);
        self::assertTrue($seaLevel->seaLevel);
    }

    #[Test]
    public function measuringIncludesHighSpeedRailLine(): void
    {
        self::assertContains(FeatureType::HighSpeedRailLine, self::featureTypes(QuestionCategory::Measuring));
    }

    #[Test]
    public function measuringIncludesTheAdminBorderTypes(): void
    {
        $features = self::featureTypes(QuestionCategory::Measuring);

        self::assertContains(FeatureType::BorderInternational, $features);
        self::assertContains(FeatureType::Border1st, $features);
        self::assertContains(FeatureType::Border2nd, $features);
    }

    #[Test]
    public function aCompactSmallGameServesTheShorterThermometerLadders(): void
    {
        self::assertSame(
            ['1 km', '2 km'],
            self::thermometerLabels(GameSize::Small, Edition::Metric, [CustomRule::CompactThermometer]),
        );
        self::assertSame(
            ['½ mi', '1 mi'],
            self::thermometerLabels(GameSize::Small, Edition::Imperial, [CustomRule::CompactThermometer]),
        );
    }

    #[Test]
    public function anOfficialSmallGameKeepsTheFullThermometerLadders(): void
    {
        self::assertSame(
            ['1 km', '5 km'],
            self::thermometerLabels(GameSize::Small, Edition::Metric, []),
        );
        self::assertSame(
            ['½ mi', '3 mi'],
            self::thermometerLabels(GameSize::Small, Edition::Imperial, []),
        );
    }

    #[Test]
    public function expertDistancesReplaceBothLaddersPerSize(): void
    {
        $rules = [CustomRule::ExpertDistances, CustomRule::CompactThermometer];
        $labels = static function (GameSize $size, QuestionCategory $key) use ($rules): array {
            $categories = CatalogDefinition::forGame($size, Edition::Imperial, $rules);
            foreach ($categories as $category) {
                if ($category->key === $key) {
                    return array_column($category->options, 'label');
                }
            }

            return [];
        };

        self::assertSame(['2 mi', '5 mi'], $labels(GameSize::Small, QuestionCategory::Thermometer));
        self::assertSame(['5 mi', '10 mi'], $labels(GameSize::Medium, QuestionCategory::Thermometer));
        self::assertSame(['25 mi', '50 mi'], $labels(GameSize::Large, QuestionCategory::Thermometer));
        self::assertSame(['¼ mi', '½ mi', '1 mi', '3 mi', '5 mi'], $labels(GameSize::Medium, QuestionCategory::Radar));
        self::assertSame(['¼ mi', '5 mi', '10 mi', '25 mi', '50 mi'], $labels(GameSize::Large, QuestionCategory::Radar));
    }

    #[Test]
    public function expertCategoriesRemoveMeasuringAndTentacles(): void
    {
        $keys = array_column(CatalogDefinition::all([CustomRule::ExpertCategories]), 'key');

        self::assertSame(
            [QuestionCategory::Radar, QuestionCategory::Thermometer, QuestionCategory::Matching, QuestionCategory::Photos],
            $keys,
        );
    }

    /**
     * @param list<CustomRule> $rules
     *
     * @return list<string>
     */
    private static function thermometerLabels(GameSize $size, Edition $edition, array $rules): array
    {
        foreach (CatalogDefinition::forGame($size, $edition, $rules) as $category) {
            if ($category->key === QuestionCategory::Thermometer) {
                return array_map(static fn (CatalogOption $option): string => $option->label, $category->options);
            }
        }

        self::fail('No thermometer category.');
    }

    #[Test]
    public function theExpertPhotoListGrowsWithTheGameSizeAndRandomPhotoIsItsOwnRule(): void
    {
        $count = static function (GameSize $size, CustomRule ...$rules): int {
            foreach (CatalogDefinition::forGame($size, Edition::Metric, array_values($rules)) as $category) {
                if ($category->key === QuestionCategory::Photos) {
                    return count($category->options);
                }
            }

            return 0;
        };

        self::assertSame(8, $count(GameSize::Small, CustomRule::ExpertPhotos));
        self::assertSame(14, $count(GameSize::Medium, CustomRule::ExpertPhotos));
        self::assertSame(18, $count(GameSize::Large, CustomRule::ExpertPhotos));
        $both = [CustomRule::ExpertPhotos, CustomRule::RandomPhoto];
        self::assertSame(19, $count(GameSize::Large, ...$both));
        self::assertSame($count(GameSize::Small) + 1, $count(GameSize::Small, CustomRule::RandomPhoto));
    }

    /** @return list<FeatureType> */
    private static function featureTypes(QuestionCategory $key): array
    {
        $types = [];
        foreach (self::category($key)->options as $option) {
            if ($option->featureType !== null && !$option->stationNameLength) {
                $types[] = $option->featureType;
            }
        }

        return $types;
    }

    private static function category(QuestionCategory $key): CatalogCategory
    {
        foreach (CatalogDefinition::all() as $category) {
            if ($category->key === $key) {
                return $category;
            }
        }

        self::fail(sprintf('No catalog category for %s.', $key->value));
    }
}
