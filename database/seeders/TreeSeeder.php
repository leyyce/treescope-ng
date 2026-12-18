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

        $conditions = TreeCondition::all();
        $confidences = TreeLocationConfidence::all();
        $speciesByName = TreeSpecies::all()->keyBy('name');

        // Seed deterministic trees across all seeded species well-spaced around Fulda, Germany
        $demoTrees = [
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

        foreach ($demoTrees as $index => $treeData) {
            $species = $speciesByName->get($treeData['species']);
            if (! $species) {
                continue;
            }

            Tree::create([
                'user_id' => $expert->id,
                'tree_species_id' => $species->id,
                'tree_condition_id' => $conditions[$index % $conditions->count()]->id,
                'tree_location_confidence_id' => $confidences[$index % $confidences->count()]->id,
                'location' => Point::makeGeodetic($treeData['lat'], $treeData['lng']),
            ]);
        }
    }
}
