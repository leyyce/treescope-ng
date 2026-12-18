<?php

namespace Database\Seeders;

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeMeasurement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TreeMeasurementSeeder extends Seeder
{
    /**
     * Seed a compact, realistic set of unsubmitted demo measurements staged in two chronological phases.
     *
     * No HTTP calls are performed here: all rows start as `unsubmitted` with pre-assigned
     * `winnow_submission_id` UUIDs so `php artisan winnow:sync-pending` can replay them
     * deterministically in `created_at ASC` order through Winnow:
     *
     * - Phase A (10-5 days ago): Expert reference measurements (trust_level 85, height >= 20m,
     *   step_length_measured = true, no notes) designed to auto-approve during cold-start and
     *   build a genuine approved μ/σ baseline per concrete species.
     * - Phase B (2 days ago to today): Mixed citizen measurements across trust levels, distance
     *   methods, collective species, and mild/strong outliers that organically land in
     *   `pending_review` (across review tiers) and occasional `auto_rejected`.
     */
    public function run(): void
    {
        $expert = User::where('email', 'expert@treescope.de')->firstOrFail();
        $trustedCitizen = User::where('email', 'trusted.citizen@treescope.de')->firstOrFail();
        $newCitizen = User::where('email', 'new.citizen@treescope.de')->firstOrFail();

        $treesBySpecies = Tree::with('treeSpecies')
            ->get()
            ->groupBy(fn (Tree $tree): string => $tree->treeSpecies->name);

        $now = CarbonImmutable::now();

        $specs = [
            // --- Phase A: Expert reference baseline (older created_at) ---
            // Amerikanische Birke (3 reference measurements)
            ['species' => 'Amerikanische Birke', 'tree_idx' => 0, 'user' => $expert, 'height' => 21.50, 'inclination' => 3, 'trunk_diameter' => 42, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(10)],
            ['species' => 'Amerikanische Birke', 'tree_idx' => 1, 'user' => $expert, 'height' => 24.00, 'inclination' => 5, 'trunk_diameter' => 48, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(9)->addHours(2)],
            ['species' => 'Amerikanische Birke', 'tree_idx' => 2, 'user' => $expert, 'height' => 26.50, 'inclination' => 4, 'trunk_diameter' => 54, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(8)->addHours(4)],

            // Gemeine Fichte (4 reference measurements)
            ['species' => 'Gemeine Fichte', 'tree_idx' => 0, 'user' => $expert, 'height' => 26.00, 'inclination' => 2, 'trunk_diameter' => 52, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(8)],
            ['species' => 'Gemeine Fichte', 'tree_idx' => 1, 'user' => $expert, 'height' => 29.50, 'inclination' => 3, 'trunk_diameter' => 60, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(7)->addHours(3)],
            ['species' => 'Gemeine Fichte', 'tree_idx' => 2, 'user' => $expert, 'height' => 32.00, 'inclination' => 1, 'trunk_diameter' => 66, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(6)->addHours(5)],
            ['species' => 'Gemeine Fichte', 'tree_idx' => 0, 'user' => $expert, 'height' => 28.00, 'inclination' => 4, 'trunk_diameter' => 56, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(6)->addHours(8)],

            // Waldkiefer (3 reference measurements)
            ['species' => 'Waldkiefer', 'tree_idx' => 0, 'user' => $expert, 'height' => 22.00, 'inclination' => 4, 'trunk_diameter' => 44, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(6)],
            ['species' => 'Waldkiefer', 'tree_idx' => 1, 'user' => $expert, 'height' => 25.50, 'inclination' => 6, 'trunk_diameter' => 50, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(5)->addHours(2)],
            ['species' => 'Waldkiefer', 'tree_idx' => 2, 'user' => $expert, 'height' => 24.00, 'inclination' => 5, 'trunk_diameter' => 47, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(5)->addHours(6)],

            // --- Phase B: Mixed citizen submissions (newer created_at) ---
            // Plausible citizen measurements (expected pending_review across peer/community tiers)
            ['species' => 'Amerikanische Birke', 'tree_idx' => 0, 'user' => $trustedCitizen, 'height' => 23.00, 'inclination' => 5, 'trunk_diameter' => 46, 'step_length_measured' => true, 'note' => 'Measured along paved forest trail.', 'created_at' => $now->subDays(2)],
            ['species' => 'Gemeine Fichte', 'tree_idx' => 1, 'user' => $trustedCitizen, 'height' => 27.50, 'inclination' => 4, 'trunk_diameter' => 55, 'step_length_measured' => false, 'note' => null, 'created_at' => $now->subDays(2)->addHours(3)],
            ['species' => 'Waldkiefer', 'tree_idx' => 0, 'user' => $newCitizen, 'height' => 23.50, 'inclination' => 6, 'trunk_diameter' => 46, 'step_length_measured' => true, 'note' => null, 'created_at' => $now->subDays(1)->addHours(2)],
            ['species' => 'Amerikanische Birke', 'tree_idx' => 1, 'user' => $newCitizen, 'height' => 18.00, 'inclination' => 8, 'trunk_diameter' => 34, 'step_length_measured' => false, 'note' => 'Estimated distance from slope edge.', 'created_at' => $now->subDays(1)->addHours(6)],

            // Collective species (trigger std = 0.0 fallback in SpeciesStatsCalculator)
            ['species' => 'Unbekannt', 'tree_idx' => 0, 'user' => $trustedCitizen, 'height' => 16.50, 'inclination' => 7, 'trunk_diameter' => 38, 'step_length_measured' => true, 'note' => 'Canopy foliage too high to identify species.', 'created_at' => $now->subHours(20)],
            ['species' => 'Andere', 'tree_idx' => 0, 'user' => $newCitizen, 'height' => 14.00, 'inclination' => 10, 'trunk_diameter' => 30, 'step_length_measured' => false, 'note' => 'Ornamental park species not in catalog.', 'created_at' => $now->subHours(16)],

            // Mild outliers (expected lower pending_review / expert_review)
            ['species' => 'Gemeine Fichte', 'tree_idx' => 2, 'user' => $trustedCitizen, 'height' => 41.00, 'inclination' => 15, 'trunk_diameter' => 92, 'step_length_measured' => false, 'note' => 'Exceptionally tall solitary spruce on ridge.', 'created_at' => $now->subHours(12)],
            ['species' => 'Waldkiefer', 'tree_idx' => 2, 'user' => $newCitizen, 'height' => 11.50, 'inclination' => 18, 'trunk_diameter' => 22, 'step_length_measured' => false, 'note' => 'Wind-bent pine near clearing.', 'created_at' => $now->subHours(8)],

            // Strong outliers (expected very low confidence / auto_rejected)
            ['species' => 'Amerikanische Birke', 'tree_idx' => 2, 'user' => $newCitizen, 'height' => 1.20, 'inclination' => 65, 'trunk_diameter' => 5, 'step_length_measured' => false, 'note' => 'Rough visual estimate in heavy fog.', 'created_at' => $now->subHours(4)],
            ['species' => 'Gemeine Fichte', 'tree_idx' => 1, 'user' => $newCitizen, 'height' => 95.00, 'inclination' => 70, 'trunk_diameter' => 250, 'step_length_measured' => false, 'note' => 'Uncertain reading, crown partially obscured.', 'created_at' => $now->subHours(1)],
        ];

        foreach ($specs as $spec) {
            $speciesTrees = $treesBySpecies->get($spec['species']);
            if (! $speciesTrees || $speciesTrees->isEmpty()) {
                continue;
            }

            $tree = $speciesTrees[$spec['tree_idx'] % $speciesTrees->count()];

            $measurement = new TreeMeasurement([
                'tree_id' => $tree->id,
                'user_id' => $spec['user']->id,
                'height' => $spec['height'],
                'inclination' => $spec['inclination'],
                'trunk_diameter' => $spec['trunk_diameter'],
                'step_length_measured' => $spec['step_length_measured'],
                'note' => $spec['note'],
                'winnow_submission_id' => (string) Str::uuid(),
                'validation_status' => ValidationStatus::Unsubmitted,
            ]);
            $measurement->created_at = $spec['created_at'];
            $measurement->updated_at = $spec['created_at'];
            $measurement->save();
        }
    }
}
