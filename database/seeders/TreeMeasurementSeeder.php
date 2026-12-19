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
     * Seed a rich, realistic set of ~160 unsubmitted demo measurements staged in two chronological phases.
     *
     * No HTTP calls are performed here: all rows start as `unsubmitted` with pre-assigned
     * `winnow_submission_id` UUIDs so `php artisan winnow:sync-pending` can replay them
     * deterministically in `created_at ASC` order through Winnow:
     *
     * - Phase A (14-7 days ago): Expert reference measurements (trust_level >= 78, height >= 20m,
     *   step_length_measured = true, no notes) designed to auto-approve during cold-start and
     *   build a genuine approved μ/σ baseline per concrete species.
     * - Phase B (6 days ago to today): Rich multi-page measurements across Fulda showcase trees
     *   (16+ measurements on key Fulda trees for multi-page `trees/show` testing) and regional trees,
     *   producing a realistic mix of auto-approved, pending_review (across peer/community/expert tiers),
     *   and auto-rejected submissions.
     */
    public function run(): void
    {
        $expert = User::where('email', 'expert@treescope.de')->firstOrFail();
        $trustedCitizen = User::where('email', 'trusted.citizen@treescope.de')->firstOrFail();
        $newCitizen = User::where('email', 'new.citizen@treescope.de')->firstOrFail();

        $experts = User::role('Expert')->get();
        if ($experts->isEmpty()) {
            $experts = collect([$expert]);
        }

        $citizens = User::role('User')->whereNotNull('email_verified_at')->get();
        if ($citizens->isEmpty()) {
            $citizens = collect([$trustedCitizen, $newCitizen]);
        }

        $lowTrustCitizens = $citizens->filter(fn (User $u): bool => $u->trust_level < 30)->values();
        $midTrustCitizens = $citizens->filter(fn (User $u): bool => $u->trust_level >= 30 && $u->trust_level < 75)->values();
        $highTrustCitizens = $citizens->filter(fn (User $u): bool => $u->trust_level >= 75)->values();

        $lowTrustCitizens = $lowTrustCitizens->isNotEmpty() ? $lowTrustCitizens : collect([$newCitizen]);
        $midTrustCitizens = $midTrustCitizens->isNotEmpty() ? $midTrustCitizens : collect([$trustedCitizen]);
        $highTrustCitizens = $highTrustCitizens->isNotEmpty() ? $highTrustCitizens : collect([$expert]);

        $allTrees = Tree::with('treeSpecies')->orderBy('created_at', 'asc')->orderBy('id', 'asc')->get();
        $treesBySpecies = $allTrees->groupBy(fn (Tree $tree): string => $tree->treeSpecies->name);

        // Realistic species profiles (mean height [m], inclination [deg], trunk diameter [cm])
        $speciesProfiles = [
            'Amerikanische Birke' => ['h' => 23.5, 'hSpread' => 2.8, 'inc' => 4, 'dbh' => 46, 'dbhSpread' => 7],
            'Gemeine Fichte' => ['h' => 28.5, 'hSpread' => 3.4, 'inc' => 3, 'dbh' => 58, 'dbhSpread' => 9],
            'Waldkiefer' => ['h' => 24.0, 'hSpread' => 2.6, 'inc' => 5, 'dbh' => 48, 'dbhSpread' => 7],
            'Unbekannt' => ['h' => 18.0, 'hSpread' => 4.5, 'inc' => 7, 'dbh' => 40, 'dbhSpread' => 10],
            'Andere' => ['h' => 16.5, 'hSpread' => 4.0, 'inc' => 8, 'dbh' => 36, 'dbhSpread' => 9],
        ];

        $plausibleNotes = [
            null,
            null,
            'Measured along paved forest trail with clear trunk visibility.',
            'Clear sightline to crown tip; calm wind conditions.',
            'Measured from level ground at ~20m distance.',
            'Slight understory foliage near base, DBH measured at 1.3m.',
        ];

        $outlierNotes = [
            'Rough visual estimate in heavy fog.',
            'Crown partially obscured by neighboring canopy.',
            'Steep slope made distance estimation difficult.',
            'Measured hastily from roadside without step calibration.',
            'Unusual wind-bent trunk near forest edge.',
        ];

        $now = CarbonImmutable::now();
        $records = [];

        $pushMeasurement = function (
            Tree $tree,
            User $author,
            float $height,
            int $inclination,
            int $trunkDiameter,
            bool $stepLengthMeasured,
            ?string $note,
            CarbonImmutable $createdAt,
        ) use (&$records): void {
            $timestamp = $createdAt->toDateTimeString();
            $records[] = [
                'id' => (string) Str::uuid(),
                'tree_id' => $tree->id,
                'user_id' => $author->id,
                'height' => round(max(0.5, $height), 2),
                'inclination' => max(0, min(90, $inclination)),
                'trunk_diameter' => max(2, $trunkDiameter),
                'step_length_measured' => $stepLengthMeasured,
                'note' => $note,
                'winnow_submission_id' => (string) Str::uuid(),
                'validation_status' => ValidationStatus::Unsubmitted->value,
                'confidence_score' => null,
                'winnow_status_updated_at' => null,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        };

        mt_srand(20261219);

        // --- Phase A: Expert reference baseline (14 to 7 days ago) ---
        // 6 reference measurements per concrete species (18 total) -> auto-approve cleanly and establish μ/σ
        $phaseAOffsetHours = 0;
        foreach (['Amerikanische Birke', 'Gemeine Fichte', 'Waldkiefer'] as $speciesName) {
            $speciesTrees = $treesBySpecies->get($speciesName);
            if (! $speciesTrees || $speciesTrees->isEmpty()) {
                continue;
            }
            $profile = $speciesProfiles[$speciesName];

            for ($i = 0; $i < 6; $i++) {
                $tree = $speciesTrees[$i % min(3, $speciesTrees->count())];
                $author = $i < 4 ? $expert : $experts[$i % $experts->count()];
                $jitter = (($i % 3) - 1) * ($profile['hSpread'] * 0.55);
                $dbhJitter = (int) round((($i % 3) - 1) * ($profile['dbhSpread'] * 0.55));

                $pushMeasurement(
                    tree: $tree,
                    author: $author,
                    height: max(20.5, $profile['h'] + $jitter),
                    inclination: max(1, $profile['inc'] + (($i % 3) - 1)),
                    trunkDiameter: max(25, $profile['dbh'] + $dbhJitter),
                    stepLengthMeasured: true,
                    note: null,
                    createdAt: $now->subDays(14)->addHours($phaseAOffsetHours),
                );
                $phaseAOffsetHours += 7;
            }
        }

        // --- Phase B1: Multi-page showcase Fulda trees (15 additional measurements each on the 3 primary Fulda trees) ---
        // Ensures clicking primary Fulda trees immediately exercises multi-page pagination (17-18 measurements per tree)
        $phaseBOffsetMinutes = 0;
        foreach (['Amerikanische Birke', 'Gemeine Fichte', 'Waldkiefer'] as $speciesName) {
            $speciesTrees = $treesBySpecies->get($speciesName);
            if (! $speciesTrees || $speciesTrees->isEmpty()) {
                continue;
            }
            $showcaseTree = $speciesTrees[0];
            $profile = $speciesProfiles[$speciesName];

            for ($i = 0; $i < 15; $i++) {
                $bucket = $i % 10;
                $createdAt = $now->subDays(6)->addMinutes($phaseBOffsetMinutes);
                $phaseBOffsetMinutes += 35;

                if ($bucket <= 2) {
                    // Plausible high-trust / expert reading (likely auto_approved)
                    $author = $bucket === 0 ? $expert : $highTrustCitizens[$i % $highTrustCitizens->count()];
                    $delta = (mt_rand(-80, 80) / 100) * $profile['hSpread'];
                    $pushMeasurement(
                        tree: $showcaseTree,
                        author: $author,
                        height: max(20.0, $profile['h'] + $delta),
                        inclination: $profile['inc'] + mt_rand(-2, 2),
                        trunkDiameter: $profile['dbh'] + mt_rand(-$profile['dbhSpread'], $profile['dbhSpread']),
                        stepLengthMeasured: true,
                        note: null,
                        createdAt: $createdAt,
                    );
                } elseif ($bucket <= 6) {
                    // Plausible citizen reading across mid/low trust (lands in peer_review / community_review)
                    $author = $bucket <= 4
                        ? $midTrustCitizens[$i % $midTrustCitizens->count()]
                        : $lowTrustCitizens[$i % $lowTrustCitizens->count()];
                    $delta = (mt_rand(-120, 120) / 100) * $profile['hSpread'];
                    $pushMeasurement(
                        tree: $showcaseTree,
                        author: $author,
                        height: max(8.0, $profile['h'] + $delta),
                        inclination: $profile['inc'] + mt_rand(-2, 6),
                        trunkDiameter: $profile['dbh'] + mt_rand(-10, 10),
                        stepLengthMeasured: $bucket % 2 === 0,
                        note: $plausibleNotes[$i % count($plausibleNotes)],
                        createdAt: $createdAt,
                    );
                } elseif ($bucket <= 8) {
                    // Mild outlier (lands in lower pending_review / expert_review)
                    $author = $bucket === 7 ? $trustedCitizen : $lowTrustCitizens[$i % $lowTrustCitizens->count()];
                    $highSide = $i % 2 === 0;
                    $pushMeasurement(
                        tree: $showcaseTree,
                        author: $author,
                        height: $highSide ? $profile['h'] + mt_rand(12, 19) : max(6.5, $profile['h'] - mt_rand(10, 14)),
                        inclination: mt_rand(14, 28),
                        trunkDiameter: $highSide ? $profile['dbh'] + mt_rand(30, 50) : max(14, $profile['dbh'] - mt_rand(20, 28)),
                        stepLengthMeasured: false,
                        note: $outlierNotes[$i % count($outlierNotes)],
                        createdAt: $createdAt,
                    );
                } else {
                    // Strong outlier (expected auto_rejected)
                    $author = $lowTrustCitizens[$i % $lowTrustCitizens->count()];
                    $tooTall = $i % 2 === 0;
                    $pushMeasurement(
                        tree: $showcaseTree,
                        author: $author,
                        height: $tooTall ? mt_rand(82, 118) : (mt_rand(8, 22) / 10),
                        inclination: mt_rand(55, 78),
                        trunkDiameter: $tooTall ? mt_rand(210, 320) : mt_rand(3, 7),
                        stepLengthMeasured: false,
                        note: $outlierNotes[$i % count($outlierNotes)],
                        createdAt: $createdAt,
                    );
                }
            }
        }

        // --- Phase B2: Distributed measurements across all remaining Fulda & Central European trees ---
        // Keeps ~30% of non-showcase trees unverified (pending/rejected only) so QA Tree Map looks lively
        $showcaseIds = collect(['Amerikanische Birke', 'Gemeine Fichte', 'Waldkiefer'])
            ->map(fn (string $name): ?string => $treesBySpecies->get($name)?->first()?->id)
            ->filter()
            ->all();

        foreach ($allTrees as $treeIndex => $tree) {
            if (in_array($tree->id, $showcaseIds, true)) {
                continue;
            }

            $speciesName = $tree->treeSpecies->name;
            $profile = $speciesProfiles[$speciesName] ?? $speciesProfiles['Andere'];
            $isCollective = in_array($speciesName, ['Unbekannt', 'Andere'], true);
            $keepUnverified = $isCollective || ($treeIndex % 3 === 1);
            $countForTree = ($treeIndex % 4 === 0) ? 3 : 2;

            for ($j = 0; $j < $countForTree; $j++) {
                $createdAt = $now->subDays(4)->addMinutes($phaseBOffsetMinutes);
                $phaseBOffsetMinutes += 25;

                $roll = ($treeIndex + $j * 3) % 10;

                if (! $keepUnverified && $j === 0 && $roll <= 4) {
                    // Auto-approve caliber reading so verified trees appear across Germany as well
                    $author = $experts[$treeIndex % $experts->count()];
                    $delta = (mt_rand(-70, 70) / 100) * $profile['hSpread'];
                    $pushMeasurement(
                        tree: $tree,
                        author: $author,
                        height: max(20.5, $profile['h'] + $delta),
                        inclination: $profile['inc'] + mt_rand(-1, 2),
                        trunkDiameter: $profile['dbh'] + mt_rand(-6, 6),
                        stepLengthMeasured: true,
                        note: null,
                        createdAt: $createdAt,
                    );
                } elseif ($roll === 9 && ! $isCollective) {
                    // Strong outlier -> auto_rejected
                    $author = $lowTrustCitizens[($treeIndex + $j) % $lowTrustCitizens->count()];
                    $tooTall = ($treeIndex + $j) % 2 === 0;
                    $pushMeasurement(
                        tree: $tree,
                        author: $author,
                        height: $tooTall ? mt_rand(85, 115) : (mt_rand(9, 24) / 10),
                        inclination: mt_rand(58, 80),
                        trunkDiameter: $tooTall ? mt_rand(200, 300) : mt_rand(3, 6),
                        stepLengthMeasured: false,
                        note: $outlierNotes[($treeIndex + $j) % count($outlierNotes)],
                        createdAt: $createdAt,
                    );
                } elseif ($roll >= 7 && ! $isCollective) {
                    // Mild outlier -> expert_review / lower pending_review
                    $author = $midTrustCitizens[($treeIndex + $j) % $midTrustCitizens->count()];
                    $pushMeasurement(
                        tree: $tree,
                        author: $author,
                        height: $profile['h'] + mt_rand(11, 18),
                        inclination: mt_rand(15, 26),
                        trunkDiameter: $profile['dbh'] + mt_rand(28, 45),
                        stepLengthMeasured: false,
                        note: $outlierNotes[($treeIndex + $j) % count($outlierNotes)],
                        createdAt: $createdAt,
                    );
                } else {
                    // Regular citizen measurement -> peer_review / community_review
                    $author = ($j % 2 === 0)
                        ? $midTrustCitizens[($treeIndex + $j) % $midTrustCitizens->count()]
                        : $lowTrustCitizens[($treeIndex + $j) % $lowTrustCitizens->count()];
                    $delta = (mt_rand(-100, 100) / 100) * $profile['hSpread'];
                    $pushMeasurement(
                        tree: $tree,
                        author: $author,
                        height: max(7.0, $profile['h'] + $delta),
                        inclination: $profile['inc'] + mt_rand(0, 6),
                        trunkDiameter: $profile['dbh'] + mt_rand(-8, 8),
                        stepLengthMeasured: ($treeIndex + $j) % 2 === 0,
                        note: $plausibleNotes[($treeIndex + $j) % count($plausibleNotes)],
                        createdAt: $createdAt,
                    );
                }
            }
        }

        mt_srand();

        foreach (array_chunk($records, 100) as $chunk) {
            TreeMeasurement::insert($chunk);
        }
    }
}
