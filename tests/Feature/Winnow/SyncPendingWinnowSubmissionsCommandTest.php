<?php

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use App\Models\TreeSpecies;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\TreeConditionSeeder;
use Database\Seeders\TreeLocationConfidenceSeeder;
use Database\Seeders\TreeMeasurementSeeder;
use Database\Seeders\TreePhotoSeeder;
use Database\Seeders\TreeSeeder;
use Database\Seeders\TreeSpeciesSeeder;
use Database\Seeders\TrustLevelSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    config()->set('winnow.base_url', 'http://winnow-api:8000');
    config()->set('winnow.api_key', 'wnw_test_secret_key');
    config()->set('winnow.project_slug', 'tree-app');
    config()->set('winnow.timeout_seconds', 5);
});

function seedUnsubmittedMeasurement(
    Tree $tree,
    User $user,
    CarbonImmutable $createdAt,
    float $height,
    int $inclination = 4,
    int $trunkDiameter = 45,
    ?string $submissionId = null,
    ValidationStatus $status = ValidationStatus::Unsubmitted,
): TreeMeasurement {
    $measurement = new TreeMeasurement([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => $height,
        'inclination' => $inclination,
        'trunk_diameter' => $trunkDiameter,
        'step_length_measured' => true,
        'winnow_submission_id' => $submissionId,
        'validation_status' => $status,
    ]);
    $measurement->created_at = $createdAt;
    $measurement->updated_at = $createdAt;
    $measurement->save();

    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $user->id,
        'path' => "tree-photos/{$measurement->id}-1.jpg",
        'note' => null,
    ]);
    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $user->id,
        'path' => "tree-photos/{$measurement->id}-2.jpg",
        'note' => null,
    ]);

    return $measurement;
}

test('winnow:sync-pending submits unsubmitted measurements in deterministic created_at ASC, id ASC order and recalculates species_stats per item', function () {
    $user = User::factory()->create();
    $user->forceFill(['trust_level' => 85])->save();
    $user->syncRoles(['Expert']);

    $species = TreeSpecies::factory()->create(['name' => 'Gemeine Fichte']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $now = CarbonImmutable::now();
    $existingSubmissionId = (string) Str::uuid();

    // Create out of chronological order to prove explicit ORDER BY created_at ASC, id ASC
    $newest = seedUnsubmittedMeasurement($tree, $user, $now->subHours(1), height: 30.0);
    $oldest = seedUnsubmittedMeasurement($tree, $user, $now->subDays(5), height: 20.0, submissionId: $existingSubmissionId);
    $middle = seedUnsubmittedMeasurement($tree, $user, $now->subDays(3), height: 26.0, submissionId: null);

    // Already approved measurement on another species or status should not be re-submitted
    $alreadyPending = seedUnsubmittedMeasurement($tree, $user, $now->subDays(10), height: 22.0, status: ValidationStatus::PendingReview);

    $capturedRequests = [];

    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => function (Request $request) use (&$capturedRequests, $oldest, $middle) {
            $capturedRequests[] = $request->data();
            $measurementId = $request['metadata']['measurement_id'];

            // First two auto-approve so the third sees a genuine approved baseline (mean 23.0, std > 0)
            $status = in_array($measurementId, [$oldest->id, $middle->id], true)
                ? 'approved'
                : 'pending_review';
            $score = $status === 'approved' ? 86.0 : 62.5;

            return Http::response([
                'submission_id' => $request['metadata']['submission_id'],
                'project_slug' => 'tree-app',
                'entity_type' => 'tree',
                'entity_id' => $request['metadata']['entity_id'],
                'measurement_id' => $measurementId,
                'ledger_entry_id' => (string) Str::uuid(),
                'created_at' => '2026-12-18T18:00:00Z',
                'status' => $status,
                'supersedes' => null,
                'supersede_reason' => null,
                'trust_delta' => 0,
                'confidence_score' => $score,
                'breakdown' => [],
                'required_validations' => [],
                'thresholds' => ['auto_approve_min' => 80, 'manual_review_min' => 20],
                'votes' => [],
            ], 201);
        },
    ]);

    $this->artisan('winnow:sync-pending')
        ->expectsOutputToContain('submitted: 3 | approved: 2 | pending_review: 1 | rejected: 0 | failed: 0')
        ->assertExitCode(0);

    // Verify strict chronological submission order & alreadyPending excluded
    expect(array_column(array_column($capturedRequests, 'metadata'), 'measurement_id'))
        ->toBe([$oldest->id, $middle->id, $newest->id])
        ->and($capturedRequests[0]['metadata']['submission_id'])->toBe($existingSubmissionId)
        ->and(Str::isUuid($capturedRequests[1]['metadata']['submission_id']))->toBeTrue();

    // First two ran in cold-start (std_height = 0.0); third saw the 2 just-approved items (heights 20 & 26 => mean 23.0, std = sqrt(18))
    expect($capturedRequests[0]['payload']['species_stats']['std_height'])->toEqual(0.0)
        ->and($capturedRequests[1]['payload']['species_stats']['std_height'])->toEqual(0.0)
        ->and($capturedRequests[2]['payload']['species_stats']['mean_height'])->toEqualWithDelta(23.0, 0.0001)
        ->and($capturedRequests[2]['payload']['species_stats']['std_height'])->toEqualWithDelta(sqrt(18), 0.0001);

    // Local DB updated & winnow_status_updated_at kept null
    expect($oldest->fresh()->validation_status)->toBe(ValidationStatus::Approved)
        ->and($oldest->fresh()->confidence_score)->toBe(86.0)
        ->and($oldest->fresh()->winnow_status_updated_at)->toBeNull()
        ->and($middle->fresh()->validation_status)->toBe(ValidationStatus::Approved)
        ->and($middle->fresh()->winnow_submission_id)->toBe($capturedRequests[1]['metadata']['submission_id'])
        ->and($newest->fresh()->validation_status)->toBe(ValidationStatus::PendingReview)
        ->and($newest->fresh()->confidence_score)->toBe(62.5)
        ->and($alreadyPending->fresh()->validation_status)->toBe(ValidationStatus::PendingReview);
});

test('winnow:sync-pending continues processing remaining measurements when one fails and preserves submission_id for idempotent retry', function () {
    $user = User::factory()->create();
    $user->syncRoles(['User']);
    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $now = CarbonImmutable::now();
    $firstSubmissionId = (string) Str::uuid();

    $first = seedUnsubmittedMeasurement($tree, $user, $now->subHours(3), height: 20.0, submissionId: $firstSubmissionId);
    $second = seedUnsubmittedMeasurement($tree, $user, $now->subHours(2), height: 22.0);

    $attempt = 0;
    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => function (Request $request) use (&$attempt) {
            $attempt++;
            if ($attempt === 1) {
                return Http::response([
                    'type' => '/errors/internal',
                    'title' => 'Internal Server Error',
                    'status' => 500,
                    'detail' => 'Temporary outage',
                ], 500, ['Content-Type' => 'application/problem+json']);
            }

            return Http::response([
                'submission_id' => $request['metadata']['submission_id'],
                'project_slug' => 'tree-app',
                'entity_type' => 'tree',
                'entity_id' => $request['metadata']['entity_id'],
                'measurement_id' => $request['metadata']['measurement_id'],
                'ledger_entry_id' => (string) Str::uuid(),
                'created_at' => '2026-12-18T18:00:00Z',
                'status' => 'rejected',
                'supersedes' => null,
                'supersede_reason' => null,
                'trust_delta' => 0,
                'confidence_score' => 14.0,
                'breakdown' => [],
                'required_validations' => [],
                'thresholds' => ['auto_approve_min' => 80, 'manual_review_min' => 20],
                'votes' => [],
            ], 201);
        },
    ]);

    $this->artisan('winnow:sync-pending')
        ->expectsOutputToContain('submitted: 1 | approved: 0 | pending_review: 0 | rejected: 1 | failed: 1')
        ->assertExitCode(1);

    // First failed, stayed unsubmitted with original submission_id intact; second still ran and updated
    expect($first->fresh()->validation_status)->toBe(ValidationStatus::Unsubmitted)
        ->and($first->fresh()->winnow_submission_id)->toBe($firstSubmissionId)
        ->and($second->fresh()->validation_status)->toBe(ValidationStatus::Rejected)
        ->and($second->fresh()->confidence_score)->toBe(14.0);

    // Retrying submits the first one with the exact same submission_id (idempotent)
    $this->artisan('winnow:sync-pending')
        ->expectsOutputToContain('submitted: 1 | approved: 0 | pending_review: 0 | rejected: 1 | failed: 0')
        ->assertExitCode(0);

    expect($first->fresh()->validation_status)->toBe(ValidationStatus::Rejected)
        ->and($first->fresh()->winnow_submission_id)->toBe($firstSubmissionId);
});

test('winnow:sync-pending respects --limit option', function () {
    $user = User::factory()->create();
    $user->syncRoles(['User']);
    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $now = CarbonImmutable::now();
    seedUnsubmittedMeasurement($tree, $user, $now->subHours(3), height: 19.0);
    seedUnsubmittedMeasurement($tree, $user, $now->subHours(2), height: 21.0);

    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => function (Request $request) {
            return Http::response([
                'submission_id' => $request['metadata']['submission_id'],
                'project_slug' => 'tree-app',
                'entity_type' => 'tree',
                'entity_id' => $request['metadata']['entity_id'],
                'measurement_id' => $request['metadata']['measurement_id'],
                'ledger_entry_id' => (string) Str::uuid(),
                'created_at' => '2026-12-18T18:00:00Z',
                'status' => 'pending_review',
                'supersedes' => null,
                'supersede_reason' => null,
                'trust_delta' => 0,
                'confidence_score' => 55.0,
                'breakdown' => [],
                'required_validations' => [],
                'thresholds' => ['auto_approve_min' => 80, 'manual_review_min' => 20],
                'votes' => [],
            ], 201);
        },
    ]);

    $this->artisan('winnow:sync-pending --limit=1')
        ->expectsOutputToContain('submitted: 1')
        ->assertExitCode(0);

    expect(TreeMeasurement::where('validation_status', ValidationStatus::Unsubmitted)->count())->toBe(1);
});

test('demo seeders run completely offline and create staged unsubmitted measurements with unique photos and tiered users', function () {
    Http::fake();

    $this->seed([
        TrustLevelSeeder::class,
        UserSeeder::class,
        TreeSpeciesSeeder::class,
        TreeConditionSeeder::class,
        TreeLocationConfidenceSeeder::class,
        TreeSeeder::class,
        TreeMeasurementSeeder::class,
        TreePhotoSeeder::class,
    ]);

    Http::assertNothingSent();

    $expert = User::with('trustLevel')->where('email', 'expert@treescope.de')->firstOrFail();
    $trustedCitizen = User::with('trustLevel')->where('email', 'trusted.citizen@treescope.de')->firstOrFail();
    $newCitizen = User::with('trustLevel')->where('email', 'new.citizen@treescope.de')->firstOrFail();

    expect($expert->trust_level)->toBe(85)
        ->and($expert->trustLevel->name)->toBe('Trusted')
        ->and($trustedCitizen->trust_level)->toBe(55)
        ->and($trustedCitizen->trustLevel->name)->toBe('Partially Trusted')
        ->and($newCitizen->trust_level)->toBe(10)
        ->and($newCitizen->trustLevel->name)->toBe('Untrusted');

    $measurements = TreeMeasurement::with('treePhotos')->orderBy('created_at', 'asc')->get();

    expect(User::count())->toBeGreaterThanOrEqual(25)
        ->and(Tree::count())->toBe(45)
        ->and($measurements->count())->toBeGreaterThanOrEqual(140);

    // Ensure at least one showcase Fulda tree has > 12 measurements for multi-page pagination
    $maxPerTree = TreeMeasurement::selectRaw('tree_id, COUNT(*) as cnt')
        ->groupBy('tree_id')
        ->orderByDesc('cnt')
        ->value('cnt');
    expect((int) $maxPerTree)->toBeGreaterThanOrEqual(15);

    foreach ($measurements as $measurement) {
        $paths = $measurement->treePhotos->pluck('path')->all();

        expect($measurement->validation_status)->toBe(ValidationStatus::Unsubmitted)
            ->and($measurement->winnow_submission_id)->not->toBeNull()
            ->and(count($paths))->toBeGreaterThanOrEqual(2)
            ->and(count(array_unique($paths)))->toBe(count($paths));
    }
});
