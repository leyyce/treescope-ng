<?php

use App\Enums\ValidationStatus;
use App\Models\ProcessedWinnowEvent;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Models\TrustLevel;
use App\Models\User;
use Database\Seeders\TrustLevelSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('trust level score mapping resolves all boundary values to display tier names', function (int $score, string $expectedName) {
    expect(TrustLevel::nameForScore($score))->toBe($expectedName);
})->with([
    'negative clamped to Untrusted' => [-10, 'Untrusted'],
    'zero is Untrusted' => [0, 'Untrusted'],
    'upper bound of Untrusted' => [29, 'Untrusted'],
    'lower bound of Partially Trusted' => [30, 'Partially Trusted'],
    'middle of Partially Trusted' => [52, 'Partially Trusted'],
    'upper bound of Partially Trusted' => [74, 'Partially Trusted'],
    'lower bound of Trusted' => [75, 'Trusted'],
    'maximum of Trusted' => [100, 'Trusted'],
    'above 100 remains Trusted' => [150, 'Trusted'],
]);

test('trust level helpers resolve database records and sync user trust_level_id', function () {
    $this->seed(TrustLevelSeeder::class);

    $untrusted = TrustLevel::where('name', 'Untrusted')->firstOrFail();
    $partiallyTrusted = TrustLevel::where('name', 'Partially Trusted')->firstOrFail();
    $trusted = TrustLevel::where('name', 'Trusted')->firstOrFail();

    expect(TrustLevel::forScore(0)?->id)->toBe($untrusted->id)
        ->and(TrustLevel::forScore(29)?->id)->toBe($untrusted->id)
        ->and(TrustLevel::forScore(30)?->id)->toBe($partiallyTrusted->id)
        ->and(TrustLevel::forScore(74)?->id)->toBe($partiallyTrusted->id)
        ->and(TrustLevel::forScore(75)?->id)->toBe($trusted->id)
        ->and(TrustLevel::idForScore(100))->toBe($trusted->id);

    $user = User::factory()->create();
    $user->forceFill([
        'trust_level_id' => $untrusted->id,
    ])->save();

    expect($user->trust_level)->toBe(0)
        ->and($user->resolveTrustLevelForScore()?->id)->toBe($untrusted->id);

    $user->trust_level = 45;
    expect($user->syncTrustLevelFromScore())->toBeTrue();
    $user->save();

    expect($user->fresh()->trust_level_id)->toBe($partiallyTrusted->id)
        ->and($user->fresh()->trust_level)->toBe(45);

    $user->trust_level = 80;
    expect($user->syncTrustLevelFromScore())->toBeTrue();
    $user->save();

    expect($user->fresh()->trust_level_id)->toBe($trusted->id);
});

test('users.trust_level enforces non-negative database constraint', function () {
    $user = User::factory()->create();

    expect(fn () => DB::table('users')
        ->where('id', $user->id)
        ->update(['trust_level' => -1]))
        ->toThrow(QueryException::class);
});

test('tree measurements persist new winnow columns with strict model casts', function () {
    $user = User::factory()->create();
    $species = TreeSpecies::factory()->create();
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $submissionId = (string) Str::uuid();
    $updatedAt = Carbon::parse('2026-12-18T12:34:56Z');

    $defaultMeasurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => 14.25,
        'inclination' => 5,
        'trunk_diameter' => 38,
        'note' => 'Default values check',
    ])->fresh();

    expect($defaultMeasurement->height)->toBeFloat()->toBe(14.25)
        ->and($defaultMeasurement->inclination)->toBeInt()->toBe(5)
        ->and($defaultMeasurement->trunk_diameter)->toBeInt()->toBe(38)
        ->and($defaultMeasurement->step_length_measured)->toBeBool()->toBeFalse()
        ->and($defaultMeasurement->validation_status)->toBe(ValidationStatus::Unsubmitted)
        ->and($defaultMeasurement->winnow_submission_id)->toBeNull()
        ->and($defaultMeasurement->confidence_score)->toBeNull()
        ->and($defaultMeasurement->winnow_status_updated_at)->toBeNull();

    $defaultMeasurement->update([
        'step_length_measured' => true,
        'winnow_submission_id' => $submissionId,
        'validation_status' => ValidationStatus::PendingReview,
        'confidence_score' => 73.5,
        'winnow_status_updated_at' => $updatedAt,
    ]);

    $reloaded = $defaultMeasurement->fresh();

    expect($reloaded->step_length_measured)->toBeBool()->toBeTrue()
        ->and($reloaded->winnow_submission_id)->toBe($submissionId)
        ->and($reloaded->validation_status)->toBe(ValidationStatus::PendingReview)
        ->and($reloaded->confidence_score)->toBeFloat()->toBe(73.5)
        ->and($reloaded->winnow_status_updated_at?->equalTo($updatedAt))->toBeTrue();
});

test('processed_winnow_events enforces primary key uniqueness on event_id', function () {
    $eventId = (string) Str::uuid();
    $submissionId = (string) Str::uuid();

    ProcessedWinnowEvent::create([
        'event_id' => $eventId,
        'event_type' => 'submission.approved',
        'submission_id' => $submissionId,
        'processed_at' => now(),
    ]);

    expect(fn () => ProcessedWinnowEvent::create([
        'event_id' => $eventId,
        'event_type' => 'submission.approved',
        'submission_id' => $submissionId,
        'processed_at' => now(),
    ]))->toThrow(QueryException::class);
});
