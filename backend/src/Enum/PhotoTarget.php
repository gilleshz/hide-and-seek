<?php

declare(strict_types=1);

namespace App\Enum;

enum PhotoTarget: string
{
    case Tree = 'tree';
    case Sky = 'sky';
    case Selfie = 'selfie';
    case WidestStreet = 'widest_street';
    case TallestStructureInSightline = 'tallest_structure_in_sightline';
    case BuildingVisibleFromStation = 'building_visible_from_station';
    case TallestBuildingVisibleFromStation = 'tallest_building_from_station';
    case TraceNearestStreet = 'trace_nearest_street';
    case TwoBuildings = 'two_buildings';
    case RestaurantInterior = 'restaurant_interior';
    case TrainPlatform = 'train_platform';
    case Park = 'park';
    case GroceryStoreAisle = 'grocery_store_aisle';
    case PlaceOfWorship = 'place_of_worship';
    case StreetsTraced = 'streets_traced';
    case TallestMountainVisibleFromStation = 'tallest_mountain_from_station';
    case BiggestBodyOfWaterInZone = 'biggest_body_of_water_in_zone';
    case FiveBuildings = 'five_buildings';
    case NearestStreet = 'nearest_street';
    case SelfieAbove = 'selfie_above';
    case SelfieFront = 'selfie_front';
    case SelfieBelow = 'selfie_below';
    case ThreeTrees = 'three_trees';
    case Roundabout = 'roundabout';
    case Coastline = 'coastline';
    case InlandWater = 'inland_water';
    case ThreeBuildings = 'three_buildings';
    case StationInterior = 'station_interior';
    case SportsField = 'sports_field';
    case EveryRailStop = 'every_rail_stop';
    case RandomLocation = 'random_location';

    /** Targets shared with the standard list that the Expert list photographs differently. */
    public function hasExpertVariant(): bool
    {
        return match ($this) {
            self::WidestStreet,
            self::TallestStructureInSightline,
            self::TallestBuildingVisibleFromStation,
            self::BuildingVisibleFromStation,
            self::TrainPlatform,
            self::TallestMountainVisibleFromStation => true,
            default => false,
        };
    }

    public function label(Edition $edition, bool $expert = false): string
    {
        if ($expert && $this === self::TrainPlatform) {
            return 'a transit station platform';
        }
        if ($expert && $this === self::TallestBuildingVisibleFromStation) {
            return 'the tallest building over three storeys visible from your station';
        }

        return match ($this) {
            self::Tree => 'a tree',
            self::Sky => 'the sky',
            self::Selfie => 'yourself',
            self::WidestStreet => 'the widest street near you',
            self::TallestStructureInSightline => 'the tallest structure in your sightline',
            self::BuildingVisibleFromStation => 'any building visible from your station',
            self::TallestBuildingVisibleFromStation => 'the tallest building visible from your station',
            self::TraceNearestStreet => 'your nearest street or path, traced',
            self::TwoBuildings => 'two buildings',
            self::RestaurantInterior => 'a restaurant interior',
            self::TrainPlatform => 'a train platform',
            self::Park => 'a park',
            self::GroceryStoreAisle => 'a grocery store aisle',
            self::PlaceOfWorship => 'a place of worship',
            self::StreetsTraced => match ($edition) {
                Edition::Metric => '1 km of streets, traced',
                Edition::Imperial => 'half a mile of streets, traced',
            },
            self::TallestMountainVisibleFromStation => 'the tallest mountain visible from your station',
            self::BiggestBodyOfWaterInZone => 'the biggest body of water in your zone',
            self::FiveBuildings => 'five buildings',
            self::NearestStreet => 'your nearest street',
            self::SelfieAbove => 'yourself from above',
            self::SelfieFront => 'yourself from the front',
            self::SelfieBelow => 'yourself from below',
            self::ThreeTrees => 'the three trees nearest to your station',
            self::Roundabout => 'a roundabout',
            self::Coastline => 'a coastline',
            self::InlandWater => 'the largest inland body of water',
            self::ThreeBuildings => 'three buildings visible from your station',
            self::StationInterior => "your station's interior",
            self::SportsField => 'a sports field',
            self::EveryRailStop => 'every rail stop in your zone except your station',
            self::RandomLocation => 'a random location',
        };
    }

    public function requirement(bool $expert = false): ?string
    {
        return match ($this) {
            self::TraceNearestStreet => 'Trace it from intersection to intersection.',
            self::StreetsTraced => 'It must be continuous, with at least 5 turns and no doubling back.',
            default => $expert ? $this->expertRequirement() : null,
        };
    }

    private function expertRequirement(): ?string
    {
        return match ($this) {
            self::WidestStreet => 'Face across the street at eye level with your widest lens.',
            self::TallestStructureInSightline => 'Fit its whole width, with its top in the upper third.',
            self::TallestBuildingVisibleFromStation =>
                'From a station entrance, show the roof and full width, with the top in the upper third.',
            self::BuildingVisibleFromStation =>
                'From a station entrance, show its base, full width and up to four floors.',
            self::TrainPlatform => 'Hold the phone upright at eye level, at most 2x zoom.',
            self::TallestMountainVisibleFromStation =>
                'From a station entrance, at most 3x zoom, with the top in the upper third.',
            self::NearestStreet => 'Show both sides of the street.',
            self::SelfieAbove => 'Arm straight up, phone level with the ground, default lens.',
            self::SelfieFront => 'Arm straight out, phone upright, default lens.',
            self::SelfieBelow =>
                'Arm straight down, phone level, default lens. You fill at most a fifth of the frame.',
            self::ThreeTrees =>
                'Shoot each whole tree from a station entrance. Send extra photos in chat first.',
            self::Roundabout => 'Stand on its edge, face the centre and use your widest lens.',
            self::Coastline => 'Show water meeting land, with the horizon if possible, at most 3x zoom.',
            self::InlandWater => 'Show both shores or the horizon, at most 3x zoom.',
            self::ThreeBuildings =>
                'From a station entrance, show base, full width and up to four floors of each. Send extra photos in chat first.',
            self::StationInterior => 'Fit as much of the largest indoor space as you can, widest lens.',
            self::SportsField => 'Stand at its edge, face the centre, default lens.',
            self::EveryRailStop =>
                'Show each entrance with part of its doorway. Send extra photos in chat first.',
            self::RandomLocation => 'Go to the spot and take the photo facing the given direction.',
            default => null,
        };
    }
}
