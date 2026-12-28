<?php

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Models\User;
use App\Services\Winnow\SpeciesStatsCalculator;

function createMeasurementForSpecies(
    TreeSpecies $species,
    User $user,
    TreeCondition $condition,
    TreeLocationConfidence $confidence,
    float $height,
    int $inclination,
    int $trunkDiameter,
    ValidationStatus $status = ValidationStatus::Unsubmitted,
): TreeMeasurement {
    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    return TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => $height,
        'inclination' => $inclination,
        'trunk_diameter' => $trunkDiameter,
        'step_length_measured' => true,
        'validation_status' => $status,
    ]);
}

test('falls back to current measurement values with zero std when 0 approved measurements exist', function () {
    $user = User::factory()->create();
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);

    $current = createMeasurementForSpecies(
        $species, $user, $condition, $confidence,
        height: 18.5, inclination: 6, trunkDiameter: 42,
        status: ValidationStatus::Unsubmitted,
    );

    $stats = app(SpeciesStatsCalculator::class)->calculate($current);

    expect($stats->toArray())->toBe([
        'mean_height' => 18.5,
        'std_height' => 0.0,
        'mean_inclination' => 6.0,
        'std_inclination' => 0.0,
        'mean_trunk_diameter' => 42.0,
        'std_trunk_diameter' => 0.0,
    ]);
});

test('falls back to current measurement values with zero std when only 1 approved measurement exists', function () {
    $user = User::factory()->create();
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $species = TreeSpecies::factory()->create(['name' => 'Gemeine Fichte']);

    createMeasurementForSpecies(
        $species, $user, $condition, $confidence,
        height: 25.0, inclination: 2, trunkDiameter: 60,
        status: ValidationStatus::Approved,
    );

    $current = createMeasurementForSpecies(
        $species, $user, $condition, $confidence,
        height: 12.25, inclination: 9, trunkDiameter: 30,
        status: ValidationStatus::PendingReview,
    );

    $stats = app(SpeciesStatsCalculator::class)->calculate($current);

    expect($stats->toArray())->toBe([
        'mean_height' => 12.25,
        'std_height' => 0.0,
        'mean_inclination' => 9.0,
        'std_inclination' => 0.0,
        'mean_trunk_diameter' => 30.0,
        'std_trunk_diameter' => 0.0,
    ]);
});

test('falls back for collective species even when multiple approved measurements exist', function (string $speciesName) {
    $user = User::factory()->create();
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $species = TreeSpecies::factory()->create(['name' => $speciesName]);

    createMeasurementForSpecies(
        $species, $user, $condition, $confidence,
        height: 10.0, inclination: 2, trunkDiameter: 20,
        status: ValidationStatus::Approved,
    );
    createMeasurementForSpecies(
        $species, $user, $condition, $confidence,
        height: 30.0, inclination: 12, trunkDiameter: 80,
        status: ValidationStatus::Approved,
    );

    $current = createMeasurementForSpecies(
        $species, $user, $condition, $confidence,
        height: 15.75, inclination: 4, trunkDiameter: 35,
        status: ValidationStatus::Unsubmitted,
    );

    $stats = app(SpeciesStatsCalculator::class)->calculate($current);

    expect($stats->toArray())->toBe([
        'mean_height' => 15.75,
        'std_height' => 0.0,
        'mean_inclination' => 4.0,
        'std_inclination' => 0.0,
        'mean_trunk_diameter' => 35.0,
        'std_trunk_diameter' => 0.0,
    ]);
})->with(['Unbekannt', 'Andere']);

test('computes live AVG and STDDEV_SAMP exclusively from approved measurements of the same species', function () {
    $user = User::factory()->create();
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $targetSpecies = TreeSpecies::factory()->create(['name' => 'Amerikanische Birke']);
    $otherSpecies = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);

    // Approved measurements for target species:
    // heights: [10.0, 20.0, 30.0] => mean = 20.0, sample std = 10.0
    // inclinations: [2, 4, 6]     => mean = 4.0,  sample std = 2.0
    // diameters: [30, 50, 70]     => mean = 50.0, sample std = 20.0
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 10.0, 2, 30, ValidationStatus::Approved);
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 20.0, 4, 50, ValidationStatus::Approved);
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 30.0, 6, 70, ValidationStatus::Approved);

    // Non-approved measurements for target species (must be ignored)
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 500.0, 80, 900, ValidationStatus::PendingReview);
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 600.0, 85, 950, ValidationStatus::Unsubmitted);
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 700.0, 90, 999, ValidationStatus::Rejected);
    createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 800.0, 75, 888, ValidationStatus::Voided);

    // Approved measurement for a different species (must be ignored)
    createMeasurementForSpecies($otherSpecies, $user, $condition, $confidence, 900.0, 88, 777, ValidationStatus::Approved);

    $current = createMeasurementForSpecies($targetSpecies, $user, $condition, $confidence, 17.5, 5, 44, ValidationStatus::Unsubmitted);

    $stats = app(SpeciesStatsCalculator::class)->calculate($current);

    expect($stats->meanHeight)->toEqualWithDelta(20.0, 0.0001)
        ->and($stats->stdHeight)->toEqualWithDelta(10.0, 0.0001)
        ->and($stats->meanInclination)->toEqualWithDelta(4.0, 0.0001)
        ->and($stats->stdInclination)->toEqualWithDelta(2.0, 0.0001)
        ->and($stats->meanTrunkDiameter)->toEqualWithDelta(50.0, 0.0001)
        ->and($stats->stdTrunkDiameter)->toEqualWithDelta(20.0, 0.0001);
});
