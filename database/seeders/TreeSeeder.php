<?php

namespace Database\Seeders;

use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeSpecies;
use App\Models\User;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Database\Seeder;

class TreeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $expert = User::where('email', 'expert@treescope.de')->first()
            ?? User::firstOrFail();
        $contributors = User::query()
            ->whereNotNull('email_verified_at')
            ->get();

        $conditions = TreeCondition::all();
        $confidences = TreeLocationConfidence::all();
        $speciesList = TreeSpecies::all();
        $speciesByName = $speciesList->keyBy('name');

        // 1. Seed 13 deterministic showcase trees right inside the default Fulda viewport
        $fuldaTrees = [
            ['species' => 'Amerikanische Birke', 'lat' => 50.5558, 'lng' => 9.6745],
            ['species' => 'Amerikanische Birke', 'lat' => 50.5592, 'lng' => 9.6812],
            ['species' => 'Amerikanische Birke', 'lat' => 50.5515, 'lng' => 9.6698],

            ['species' => 'Gemeine Fichte', 'lat' => 50.5628, 'lng' => 9.6731],
            ['species' => 'Gemeine Fichte', 'lat' => 50.5651, 'lng' => 9.6854],
            ['species' => 'Gemeine Fichte', 'lat' => 50.5579, 'lng' => 9.6918],

            ['species' => 'Waldkiefer', 'lat' => 50.5482, 'lng' => 9.6826],
            ['species' => 'Waldkiefer', 'lat' => 50.5461, 'lng' => 9.6714],
            ['species' => 'Waldkiefer', 'lat' => 50.5534, 'lng' => 9.6942],

            ['species' => 'Unbekannt', 'lat' => 50.5612, 'lng' => 9.6642],
            ['species' => 'Unbekannt', 'lat' => 50.5564, 'lng' => 9.6615],

            ['species' => 'Andere', 'lat' => 50.5495, 'lng' => 9.6901],
            ['species' => 'Andere', 'lat' => 50.5642, 'lng' => 9.6789],
        ];

        $baseTime = now()->subDays(20);

        foreach ($fuldaTrees as $index => $treeData) {
            $species = $speciesByName->get($treeData['species']);
            if (! $species) {
                continue;
            }

            $tree = new Tree([
                'user_id' => $expert->id,
                'tree_species_id' => $species->id,
                'tree_condition_id' => $conditions[$index % $conditions->count()]->id,
                'tree_location_confidence_id' => $confidences[$index % $confidences->count()]->id,
                'location' => Point::makeGeodetic($treeData['lat'], $treeData['lng']),
            ]);
            $tree->created_at = $baseTime->copy()->addMinutes($index);
            $tree->updated_at = $tree->created_at;
            $tree->save();
        }

        // 2. Seed 32 additional trees distributed across inland Central European regions (guaranteed on land)
        $regions = [
            ['latMin' => 50.20, 'latMax' => 50.90, 'lngMin' => 8.80, 'lngMax' => 10.20], // Hesse / Rhön / Vogelsberg
            ['latMin' => 51.55, 'latMax' => 52.00, 'lngMin' => 10.10, 'lngMax' => 11.20], // Harz
            ['latMin' => 47.80, 'latMax' => 48.75, 'lngMin' => 7.80, 'lngMax' => 8.55],  // Black Forest
            ['latMin' => 47.65, 'latMax' => 48.60, 'lngMin' => 10.60, 'lngMax' => 12.80], // Bavaria / Alpine Foothills
            ['latMin' => 52.00, 'latMax' => 53.05, 'lngMin' => 12.40, 'lngMax' => 14.10], // Brandenburg
            ['latMin' => 50.65, 'latMax' => 51.35, 'lngMin' => 12.80, 'lngMax' => 14.30], // Saxony / Ore Mountains
            ['latMin' => 46.85, 'latMax' => 47.45, 'lngMin' => 7.40, 'lngMax' => 9.40],  // Switzerland
            ['latMin' => 47.10, 'latMax' => 47.75, 'lngMin' => 11.00, 'lngMax' => 14.50], // Austria
        ];

        mt_srand(20261218);

        for ($i = 0; $i < 32; $i++) {
            $region = $regions[$i % count($regions)];
            $lat = $region['latMin'] + (mt_rand(0, 10000) / 10000) * ($region['latMax'] - $region['latMin']);
            $lng = $region['lngMin'] + (mt_rand(0, 10000) / 10000) * ($region['lngMax'] - $region['lngMin']);
            $species = $speciesList[$i % $speciesList->count()];
            $author = $contributors[$i % $contributors->count()];

            $tree = new Tree([
                'user_id' => $author->id,
                'tree_species_id' => $species->id,
                'tree_condition_id' => $conditions[$i % $conditions->count()]->id,
                'tree_location_confidence_id' => $confidences[$i % $confidences->count()]->id,
                'location' => Point::makeGeodetic(round($lat, 5), round($lng, 5)),
            ]);
            $tree->created_at = $baseTime->copy()->addHours(12)->addMinutes($i);
            $tree->updated_at = $tree->created_at;
            $tree->save();
        }

        mt_srand();
    }
}
