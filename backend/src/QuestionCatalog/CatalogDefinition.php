<?php

declare(strict_types=1);

namespace App\QuestionCatalog;

use App\Enum\CustomRule;
use App\Enum\Edition;
use App\Enum\FeatureType;
use App\Enum\GameSize;
use App\Enum\MatchingCoordinate;
use App\Enum\PhotoTarget;
use App\Enum\QuestionCategory;
use App\Enum\WeatherMetric;

final class CatalogDefinition
{
    /**
     * @param list<CustomRule> $rules
     *
     * @return list<CatalogCategory>
     */
    public static function all(array $rules = []): array
    {
        $expertDistances = in_array(CustomRule::ExpertDistances, $rules, true);
        $categories = [
            $expertDistances ? self::expertRadar() : self::radar(),
            $expertDistances
                ? self::expertThermometer()
                : self::thermometer(in_array(CustomRule::CompactThermometer, $rules, true)),
            self::matching(in_array(CustomRule::ExpertMatching, $rules, true)),
        ];
        if (!in_array(CustomRule::ExpertCategories, $rules, true)) {
            array_push($categories, self::measuring(), self::tentacles());
        }
        $categories[] = self::photos(
            in_array(CustomRule::ExpertPhotos, $rules, true),
            in_array(CustomRule::RandomPhoto, $rules, true),
        );
        if (in_array(CustomRule::WeatherQuestions, $rules, true)) {
            $categories[] = self::weather();
        }

        return $categories;
    }

    /**
     * @param list<CustomRule> $rules
     *
     * @return list<CatalogCategory>
     */
    public static function forGame(GameSize $size, Edition $edition, array $rules = []): array
    {
        $categories = [];
        foreach (self::all($rules) as $category) {
            $options = array_filter($category->options, fn(CatalogOption $opt): bool =>
                $opt->availableInSize($size) && $opt->availableInEdition($edition));
            if ($options !== []) {
                $categories[] = new CatalogCategory(
                    key: $category->key,
                    options: array_values($options),
                );
            }
        }

        return $categories;
    }

    private static function weather(): CatalogCategory
    {
        return new CatalogCategory(
            key: QuestionCategory::Weather,
            options: array_map(
                static fn(WeatherMetric $metric): CatalogOption =>
                    new CatalogOption(label: ucfirst($metric->label()), weatherMetric: $metric),
                WeatherMetric::cases(),
            ),
        );
    }

    private static function radar(): CatalogCategory
    {
        return new CatalogCategory(
            key: QuestionCategory::Radar,
            options: [
                new CatalogOption(label: '500 m', meters: 500.0, edition: Edition::Metric),
                new CatalogOption(label: '1 km', meters: 1000.0, edition: Edition::Metric),
                new CatalogOption(label: '2 km', meters: 2000.0, edition: Edition::Metric),
                new CatalogOption(label: '5 km', meters: 5000.0, edition: Edition::Metric),
                new CatalogOption(label: '10 km', meters: 10000.0, edition: Edition::Metric),
                new CatalogOption(label: '15 km', meters: 15000.0, edition: Edition::Metric),
                new CatalogOption(label: '40 km', meters: 40000.0, edition: Edition::Metric),
                new CatalogOption(label: '80 km', meters: 80000.0, edition: Edition::Metric),
                new CatalogOption(label: '160 km', meters: 160000.0, edition: Edition::Metric),
                new CatalogOption(label: '¼ mi', meters: 402.336, edition: Edition::Imperial),
                new CatalogOption(label: '½ mi', meters: 804.672, edition: Edition::Imperial),
                new CatalogOption(label: '1 mi', meters: 1609.344, edition: Edition::Imperial),
                new CatalogOption(label: '3 mi', meters: 4828.032, edition: Edition::Imperial),
                new CatalogOption(label: '5 mi', meters: 8046.72, edition: Edition::Imperial),
                new CatalogOption(label: '10 mi', meters: 16093.44, edition: Edition::Imperial),
                new CatalogOption(label: '25 mi', meters: 40233.6, edition: Edition::Imperial),
                new CatalogOption(label: '50 mi', meters: 80467.2, edition: Edition::Imperial),
                new CatalogOption(label: '100 mi', meters: 160934.4, edition: Edition::Imperial),
                new CatalogOption(label: 'Custom', meters: null, custom: true),
            ],
        );
    }

    private static function thermometer(bool $compact): CatalogCategory
    {
        // A compact game replaces the Small upper rung (5 km / 3 mi) so a dense city is not forced into a long walk.
        $metricUpper = $compact
            ? new CatalogOption(label: '2 km', meters: 2000.0, minSize: GameSize::Small, edition: Edition::Metric)
            : new CatalogOption(label: '5 km', meters: 5000.0, minSize: GameSize::Small, edition: Edition::Metric);
        $imperialUpper = $compact
            ? new CatalogOption(label: '1 mi', meters: 1609.344, minSize: GameSize::Small, edition: Edition::Imperial)
            : new CatalogOption(label: '3 mi', meters: 4828.032, minSize: GameSize::Small, edition: Edition::Imperial);

        return new CatalogCategory(
            key: QuestionCategory::Thermometer,
            options: [
                new CatalogOption(label: '1 km', meters: 1000.0, minSize: GameSize::Small, edition: Edition::Metric),
                $metricUpper,
                new CatalogOption(label: '15 km', meters: 15000.0, minSize: GameSize::Medium, edition: Edition::Metric),
                new CatalogOption(label: '75 km', meters: 75000.0, minSize: GameSize::Large, edition: Edition::Metric),
                new CatalogOption(label: '½ mi', meters: 804.672, minSize: GameSize::Small, edition: Edition::Imperial),
                $imperialUpper,
                new CatalogOption(label: '10 mi', meters: 16093.44, minSize: GameSize::Medium, edition: Edition::Imperial),
                new CatalogOption(label: '50 mi', meters: 80467.2, minSize: GameSize::Large, edition: Edition::Imperial),
            ],
        );
    }

    private static function expertRadar(): CatalogCategory
    {
        $upToMedium = GameSize::Medium;
        $large = GameSize::Large;

        return new CatalogCategory(
            key: QuestionCategory::Radar,
            options: [
                new CatalogOption(label: '500 m', meters: 500.0, edition: Edition::Metric),
                new CatalogOption(label: '1 km', meters: 1000.0, edition: Edition::Metric, maxSize: $upToMedium),
                new CatalogOption(label: '2 km', meters: 2000.0, edition: Edition::Metric, maxSize: $upToMedium),
                new CatalogOption(label: '5 km', meters: 5000.0, edition: Edition::Metric, maxSize: $upToMedium),
                new CatalogOption(label: '10 km', meters: 10000.0, edition: Edition::Metric),
                new CatalogOption(label: '15 km', meters: 15000.0, minSize: $large, edition: Edition::Metric),
                new CatalogOption(label: '40 km', meters: 40000.0, minSize: $large, edition: Edition::Metric),
                new CatalogOption(label: '80 km', meters: 80000.0, minSize: $large, edition: Edition::Metric),
                new CatalogOption(label: '¼ mi', meters: 402.336, edition: Edition::Imperial),
                new CatalogOption(label: '½ mi', meters: 804.672, edition: Edition::Imperial, maxSize: $upToMedium),
                new CatalogOption(label: '1 mi', meters: 1609.344, edition: Edition::Imperial, maxSize: $upToMedium),
                new CatalogOption(label: '3 mi', meters: 4828.032, edition: Edition::Imperial, maxSize: $upToMedium),
                new CatalogOption(label: '5 mi', meters: 8046.72, edition: Edition::Imperial),
                new CatalogOption(label: '10 mi', meters: 16093.44, minSize: $large, edition: Edition::Imperial),
                new CatalogOption(label: '25 mi', meters: 40233.6, minSize: $large, edition: Edition::Imperial),
                new CatalogOption(label: '50 mi', meters: 80467.2, minSize: $large, edition: Edition::Imperial),
            ],
        );
    }

    private static function expertThermometer(): CatalogCategory
    {
        $small = GameSize::Small;
        $medium = GameSize::Medium;
        $large = GameSize::Large;
        $metric = Edition::Metric;
        $imperial = Edition::Imperial;

        return new CatalogCategory(
            key: QuestionCategory::Thermometer,
            options: [
                new CatalogOption(label: '3 km', meters: 3000.0, edition: $metric, maxSize: $small),
                new CatalogOption(label: '10 km', meters: 10000.0, edition: $metric, maxSize: $medium),
                new CatalogOption(label: '15 km', meters: 15000.0, minSize: $medium, edition: $metric, maxSize: $medium),
                new CatalogOption(label: '40 km', meters: 40000.0, minSize: $large, edition: $metric),
                new CatalogOption(label: '80 km', meters: 80000.0, minSize: $large, edition: $metric),
                new CatalogOption(label: '2 mi', meters: 3218.688, edition: $imperial, maxSize: $small),
                new CatalogOption(label: '5 mi', meters: 8046.72, edition: $imperial, maxSize: $medium),
                new CatalogOption(label: '10 mi', meters: 16093.44, minSize: $medium, edition: $imperial, maxSize: $medium),
                new CatalogOption(label: '25 mi', meters: 40233.6, minSize: $large, edition: $imperial),
                new CatalogOption(label: '50 mi', meters: 80467.2, minSize: $large, edition: $imperial),
            ],
        );
    }

    private static function matching(bool $expert): CatalogCategory
    {
        $featureOptions = [
            FeatureType::CommercialAirport, FeatureType::RailStation,
            FeatureType::AdminBoundary1st, FeatureType::AdminBoundary2nd,
            FeatureType::AdminBoundary3rd, FeatureType::AdminBoundary4th,
            FeatureType::Mountain, FeatureType::Park,
            FeatureType::AmusementPark, FeatureType::Zoo, FeatureType::Aquarium,
            FeatureType::GolfCourse, FeatureType::Museum, FeatureType::MovieTheater,
            FeatureType::Hospital, FeatureType::Library, FeatureType::Consulate,
        ];

        $options = array_map(fn(FeatureType $ft): CatalogOption =>
            new CatalogOption(label: $ft->value, featureType: $ft), $featureOptions);
        array_splice($options, 1, 0, [new CatalogOption(label: 'Transit Line', transitLine: true)]);
        $options[] = new CatalogOption(
            label: "Station's Name Length",
            featureType: FeatureType::TransitStation,
            stationNameLength: true,
        );

        if ($expert) {
            array_push(
                $options,
                new CatalogOption(label: 'Degree of Latitude', coordinate: MatchingCoordinate::Latitude),
                new CatalogOption(label: 'Degree of Longitude', coordinate: MatchingCoordinate::Longitude),
                new CatalogOption(label: FeatureType::MajorCity->value, featureType: FeatureType::MajorCity),
            );
        }

        return new CatalogCategory(
            key: QuestionCategory::Matching,
            options: $options,
        );
    }

    private static function measuring(): CatalogCategory
    {
        $featureOptions = [
            FeatureType::CommercialAirport, FeatureType::RailStation,
            FeatureType::HighSpeedRailLine,
            FeatureType::BorderInternational, FeatureType::Border1st, FeatureType::Border2nd,
            FeatureType::Coastline, FeatureType::BodyOfWater,
            FeatureType::Mountain, FeatureType::Park,
            FeatureType::AmusementPark, FeatureType::Zoo, FeatureType::Aquarium,
            FeatureType::GolfCourse, FeatureType::Museum, FeatureType::MovieTheater,
            FeatureType::Hospital, FeatureType::Library, FeatureType::Consulate,
        ];

        $options = array_map(fn(FeatureType $ft): CatalogOption =>
            new CatalogOption(label: $ft->value, featureType: $ft), $featureOptions);
        $options[] = new CatalogOption(label: 'Sea Level', seaLevel: true);

        return new CatalogCategory(
            key: QuestionCategory::Measuring,
            options: $options,
        );
    }

    private static function tentacles(): CatalogCategory
    {
        return new CatalogCategory(
            key: QuestionCategory::Tentacles,
            options: [
                new CatalogOption(
                    label: 'Museum',
                    featureType: FeatureType::Museum,
                    minSize: GameSize::Medium,
                    meters: 2000.0
                ),
                new CatalogOption(
                    label: 'Library',
                    featureType: FeatureType::Library,
                    minSize: GameSize::Medium,
                    meters: 2000.0
                ),
                new CatalogOption(
                    label: 'Movie Theater',
                    featureType: FeatureType::MovieTheater,
                    minSize: GameSize::Medium,
                    meters: 2000.0
                ),
                new CatalogOption(
                    label: 'Hospital',
                    featureType: FeatureType::Hospital,
                    minSize: GameSize::Medium,
                    meters: 2000.0
                ),
                new CatalogOption(
                    label: 'Zoo',
                    featureType: FeatureType::Zoo,
                    minSize: GameSize::Large,
                    meters: 25000.0
                ),
                new CatalogOption(
                    label: 'Aquarium',
                    featureType: FeatureType::Aquarium,
                    minSize: GameSize::Large,
                    meters: 25000.0
                ),
                new CatalogOption(
                    label: 'Amusement Park',
                    featureType: FeatureType::AmusementPark,
                    minSize: GameSize::Large,
                    meters: 25000.0
                ),
                new CatalogOption(
                    label: 'Rail Station',
                    featureType: FeatureType::RailStation,
                    minSize: GameSize::Large,
                    meters: 25000.0
                ),
            ],
        );
    }

    private static function photos(bool $expert, bool $random): CatalogCategory
    {
        $options = $expert ? self::expertPhotos() : self::standardPhotos();
        if ($random) {
            $options[] = new CatalogOption(label: 'Random Location', photoTarget: PhotoTarget::RandomLocation);
        }

        return new CatalogCategory(key: QuestionCategory::Photos, options: $options);
    }

    /** @return list<CatalogOption> */
    private static function standardPhotos(): array
    {
        return [
            new CatalogOption(label: 'A Tree', photoTarget: PhotoTarget::Tree),
            new CatalogOption(label: 'The Sky', photoTarget: PhotoTarget::Sky),
            new CatalogOption(label: 'You', photoTarget: PhotoTarget::Selfie),
            new CatalogOption(label: 'Widest Street', photoTarget: PhotoTarget::WidestStreet),
            new CatalogOption(label: 'Tallest Structure in Your Sightline', photoTarget: PhotoTarget::TallestStructureInSightline),
            new CatalogOption(label: 'Any Building Visible from Station', photoTarget: PhotoTarget::BuildingVisibleFromStation),
            new CatalogOption(label: 'Tallest Building Visible from Station', minSize: GameSize::Medium, photoTarget: PhotoTarget::TallestBuildingVisibleFromStation),
            new CatalogOption(label: 'Nearest Street or Path, Traced', minSize: GameSize::Medium, photoTarget: PhotoTarget::TraceNearestStreet),
            new CatalogOption(label: 'Two Buildings', minSize: GameSize::Medium, photoTarget: PhotoTarget::TwoBuildings),
            new CatalogOption(label: 'Restaurant Interior', minSize: GameSize::Medium, photoTarget: PhotoTarget::RestaurantInterior),
            new CatalogOption(label: 'Train Platform', minSize: GameSize::Medium, photoTarget: PhotoTarget::TrainPlatform),
            new CatalogOption(label: 'Park', minSize: GameSize::Medium, photoTarget: PhotoTarget::Park),
            new CatalogOption(label: 'Grocery Store Aisle', minSize: GameSize::Medium, photoTarget: PhotoTarget::GroceryStoreAisle),
            new CatalogOption(label: 'Place of Worship', minSize: GameSize::Medium, photoTarget: PhotoTarget::PlaceOfWorship),
            new CatalogOption(
                label: '1 km of Streets, Traced',
                minSize: GameSize::Large,
                edition: Edition::Metric,
                photoTarget: PhotoTarget::StreetsTraced,
            ),
            new CatalogOption(
                label: 'Half a Mile of Streets, Traced',
                minSize: GameSize::Large,
                edition: Edition::Imperial,
                photoTarget: PhotoTarget::StreetsTraced,
            ),
            new CatalogOption(label: 'Tallest Mountain Visible from Station', minSize: GameSize::Large, photoTarget: PhotoTarget::TallestMountainVisibleFromStation),
            new CatalogOption(label: 'Biggest Body of Water in Your Zone', minSize: GameSize::Large, photoTarget: PhotoTarget::BiggestBodyOfWaterInZone),
            new CatalogOption(label: 'Five Buildings', minSize: GameSize::Large, photoTarget: PhotoTarget::FiveBuildings),
        ];
    }

    /** @return list<CatalogOption> */
    private static function expertPhotos(): array
    {
        return [
            new CatalogOption(label: 'Nearest Street', photoTarget: PhotoTarget::NearestStreet),
            new CatalogOption(label: 'Selfie from Above', photoTarget: PhotoTarget::SelfieAbove),
            new CatalogOption(label: 'Selfie in Front', photoTarget: PhotoTarget::SelfieFront),
            new CatalogOption(label: 'Selfie from Below', photoTarget: PhotoTarget::SelfieBelow),
            new CatalogOption(label: 'Three Nearest Trees', photoTarget: PhotoTarget::ThreeTrees),
            new CatalogOption(label: 'Tallest Structure in Your Sightline', photoTarget: PhotoTarget::TallestStructureInSightline),
            new CatalogOption(label: 'Tallest Building from Station', photoTarget: PhotoTarget::TallestBuildingVisibleFromStation),
            new CatalogOption(label: 'Any Building Visible from Station', photoTarget: PhotoTarget::BuildingVisibleFromStation),
            new CatalogOption(label: 'Widest Street', minSize: GameSize::Medium, photoTarget: PhotoTarget::WidestStreet),
            new CatalogOption(label: 'Station Platform', minSize: GameSize::Medium, photoTarget: PhotoTarget::TrainPlatform),
            new CatalogOption(label: 'Roundabout', minSize: GameSize::Medium, photoTarget: PhotoTarget::Roundabout),
            new CatalogOption(label: 'Coastline', minSize: GameSize::Medium, photoTarget: PhotoTarget::Coastline),
            new CatalogOption(label: 'Largest Inland Water', minSize: GameSize::Medium, photoTarget: PhotoTarget::InlandWater),
            new CatalogOption(label: 'Three Buildings', minSize: GameSize::Medium, photoTarget: PhotoTarget::ThreeBuildings),
            new CatalogOption(label: "Your Station's Interior", minSize: GameSize::Large, photoTarget: PhotoTarget::StationInterior),
            new CatalogOption(label: 'Sports Field', minSize: GameSize::Large, photoTarget: PhotoTarget::SportsField),
            new CatalogOption(label: 'Every Rail Stop in Your Zone', minSize: GameSize::Large, photoTarget: PhotoTarget::EveryRailStop),
            new CatalogOption(label: 'Tallest Mountain from Station', minSize: GameSize::Large, photoTarget: PhotoTarget::TallestMountainVisibleFromStation),
        ];
    }
}
