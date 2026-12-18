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

        // Seed deterministic trees across all seeded species (3 per species) around Freiburg / Black Forest
        $demoTrees = [
            ['species' => 'Amerikanische Birke', 'lat' => 47.9959, 'lng' => 7.8522],
            ['species' => 'Amerikanische Birke', 'lat' => 47.9974, 'lng' => 7.8561],
            ['species' => 'Amerikanische Birke', 'lat' => 47.9938, 'lng' => 7.8495],

            ['species' => 'Gemeine Fichte', 'lat' => 47.9891, 'lng' => 7.8614],
            ['species' => 'Gemeine Fichte', 'lat' => 47.9912, 'lng' => 7.8652],
            ['species' => 'Gemeine Fichte', 'lat' => 47.9875, 'lng' => 7.8588],

            ['species' => 'Waldkiefer', 'lat' => 48.0015, 'lng' => 7.8442],
            ['species' => 'Waldkiefer', 'lat' => 48.0032, 'lng' => 7.8479],
            ['species' => 'Waldkiefer', 'lat' => 47.9998, 'lng' => 7.8408],

            ['species' => 'Unbekannt', 'lat' => 47.9945, 'lng' => 7.8371],
            ['species' => 'Unbekannt', 'lat' => 47.9961, 'lng' => 7.8344],

            ['species' => 'Andere', 'lat' => 47.9922, 'lng' => 7.8705],
            ['species' => 'Andere', 'lat' => 47.9904, 'lng' => 7.8732],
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
