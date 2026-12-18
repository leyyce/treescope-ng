<?php

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use App\Models\TreeSpecies;
use App\Models\User;
use App\Services\Winnow\SubmissionEnvelopeBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

test('builds a contract-compliant submission envelope with strict types and timezone-aware ISO-8601 timestamps', function () {
    config()->set('winnow.project_slug', 'tree-app');
    config()->set('winnow.client_version', '1.2.3');

    $user = User::factory()->create([
        'username' => 'alice_forester',
    ]);
    $user->syncRoles(['User', 'Expert']);
    $user->forceFill([
        'trust_level' => 62,
        'created_at' => CarbonImmutable::parse('2025-06-01T10:00:00+00:00'),
        'updated_at' => CarbonImmutable::parse('2026-12-10T12:00:00+00:00'),
    ])->save();

    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();

    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    // Seed 2 approved historical measurements to exercise live species_stats in envelope
    TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => 16.0,
        'inclination' => 4,
        'trunk_diameter' => 40,
        'step_length_measured' => true,
        'validation_status' => ValidationStatus::Approved,
    ]);
    TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => 24.0,
        'inclination' => 8,
        'trunk_diameter' => 50,
        'step_length_measured' => false,
        'validation_status' => ValidationStatus::Approved,
    ]);

    $measurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => 18.5,
        'inclination' => 4,
        'trunk_diameter' => 42,
        'note' => 'Measured from paved sidewalk',
        'step_length_measured' => true,
        'validation_status' => ValidationStatus::Unsubmitted,
    ]);

    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $user->id,
        'path' => 'tree-photos/side.jpg',
        'note' => 'Side view',
    ]);
    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $user->id,
        'path' => 'tree-photos/angle45.jpg',
        'note' => null,
    ]);
    // Duplicate path must be deduplicated so Stage 1 unique-path validator always passes
    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $user->id,
        'path' => 'tree-photos/side.jpg',
        'note' => 'Duplicate path',
    ]);

    $submissionId = (string) Str::uuid();
    $submittedAt = CarbonImmutable::parse('2026-12-15T18:30:00+02:00');

    $envelope = app(SubmissionEnvelopeBuilder::class)
        ->build($measurement, submissionId: $submissionId, submittedAt: $submittedAt)
        ->toArray();

    // Exact top-level structure
    expect(array_keys($envelope))->toBe(['metadata', 'user_context', 'payload']);

    // Metadata
    expect($envelope['metadata'])->toBe([
        'project_slug' => 'tree-app',
        'submission_id' => $submissionId,
        'entity_type' => 'tree',
        'entity_id' => $tree->id,
        'measurement_id' => $measurement->id,
        'submitted_at' => '2026-12-15T18:30:00+02:00',
        'client_version' => '1.2.3',
    ]);

    // User context
    expect($envelope['user_context']['user_id'])->toBe($user->id)
        ->and($envelope['user_context']['username'])->toBe('alice_forester')
        ->and($envelope['user_context']['role'])->toBe('expert')
        ->and($envelope['user_context']['trust_level'])->toBeInt()->toBe(62)
        ->and($envelope['user_context']['custom_data'])->toBeNull();

    // Strict timezone-aware ISO-8601 format (explicit offset or Z)
    $isoTzPattern = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/';
    expect($envelope['metadata']['submitted_at'])->toMatch($isoTzPattern)
        ->and($envelope['user_context']['account_created_at'])->toMatch($isoTzPattern)
        ->and($envelope['user_context']['account_updated_at'])->toMatch($isoTzPattern);

    // Payload contract: NO tree_id in payload, strict PHP types
    $payload = $envelope['payload'];
    expect($payload)->not->toHaveKey('tree_id')
        ->and(array_keys($payload))->toBe([
            'species_id',
            'measurement',
            'photos',
            'step_length_measured',
            'species_stats',
        ])
        ->and($payload['species_id'])->toBe($species->id)
        ->and($payload['step_length_measured'])->toBeBool()->toBeTrue()
        ->and($payload['measurement']['height'])->toBeFloat()->toBe(18.5)
        ->and($payload['measurement']['inclination'])->toBeInt()->toBe(4)
        ->and($payload['measurement']['trunk_diameter'])->toBeInt()->toBe(42)
        ->and($payload['measurement']['note'])->toBe('Measured from paved sidewalk')
        ->and($payload['photos'])->toBe([
            ['path' => 'tree-photos/side.jpg', 'note' => 'Side view'],
            ['path' => 'tree-photos/angle45.jpg', 'note' => null],
        ]);

    // Species stats strictly float and computed from the 2 approved records
    expect($payload['species_stats']['mean_height'])->toBeFloat()->toEqualWithDelta(20.0, 0.0001)
        ->and($payload['species_stats']['std_height'])->toBeFloat()->toEqualWithDelta(sqrt(32), 0.0001)
        ->and($payload['species_stats']['mean_inclination'])->toBeFloat()->toEqualWithDelta(6.0, 0.0001)
        ->and($payload['species_stats']['std_inclination'])->toBeFloat()->toEqualWithDelta(sqrt(8), 0.0001)
        ->and($payload['species_stats']['mean_trunk_diameter'])->toBeFloat()->toEqualWithDelta(45.0, 0.0001)
        ->and($payload['species_stats']['std_trunk_diameter'])->toBeFloat()->toEqualWithDelta(sqrt(50), 0.0001);
});
