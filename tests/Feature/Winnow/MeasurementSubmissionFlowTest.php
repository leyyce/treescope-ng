<?php

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    config()->set('winnow.base_url', 'http://winnow-api:8000');
    config()->set('winnow.api_key', 'wnw_test_secret_key');
    config()->set('winnow.project_slug', 'tree-app');
    config()->set('winnow.timeout_seconds', 5);
});

function createSubmissionContext(): array
{
    $user = User::factory()->create();
    $user->forceFill(['trust_level' => 55])->save();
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

    return [$user, $tree];
}

function fakeUniquePhotos(): array
{
    // Two distinct valid 1x1 PNG binaries (no GD extension required; distinct MD5 hashes)
    $pngOne = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
    $pngTwo = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

    return [
        [
            'file' => UploadedFile::fake()->createWithContent('photo-1.png', $pngOne),
            'note' => 'Side view',
        ],
        [
            'file' => UploadedFile::fake()->createWithContent('photo-2.png', $pngTwo),
            'note' => 'Trunk close-up',
        ],
    ];
}

function fakeWinnowScoringResponse(string $submissionId, string $treeId, string $measurementId, string $status, float $score): array
{
    return [
        'submission_id' => $submissionId,
        'project_slug' => 'tree-app',
        'entity_type' => 'tree',
        'entity_id' => $treeId,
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
        'thresholds' => [
            'auto_approve_min' => 80,
            'manual_review_min' => 20,
        ],
        'votes' => [],
    ];
}

test('storing a measurement persists step_length_measured, submits to Winnow, stores pending_review and leaves winnow_status_updated_at null', function () {
    Storage::fake('public');
    [$user, $tree] = createSubmissionContext();

    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => function (Request $request) {
            return Http::response(
                fakeWinnowScoringResponse(
                    submissionId: $request['metadata']['submission_id'],
                    treeId: $request['metadata']['entity_id'],
                    measurementId: $request['metadata']['measurement_id'],
                    status: 'pending_review',
                    score: 64.5,
                ),
                201,
            );
        },
    ]);

    $response = $this->actingAs($user)->post("/trees/{$tree->id}/measurements", [
        'trunk_diameter' => 42,
        'height' => 18.5,
        'inclination' => 4,
        'step_length_measured' => true,
        'note' => 'Measured from paved sidewalk',
        'photos' => fakeUniquePhotos(),
    ]);

    $response
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('success', 'Measurement saved and queued for review (Confidence Score: 64.5%).');

    $measurement = TreeMeasurement::with('treePhotos')->firstOrFail();

    expect($measurement->step_length_measured)->toBeTrue()
        ->and($measurement->validation_status)->toBe(ValidationStatus::PendingReview)
        ->and($measurement->confidence_score)->toBe(64.5)
        ->and($measurement->winnow_submission_id)->not->toBeNull()
        ->and($measurement->winnow_status_updated_at)->toBeNull()
        ->and($measurement->treePhotos)->toHaveCount(2);

    Http::assertSent(function (Request $request) use ($measurement, $tree) {
        return $request->method() === 'POST'
            && $request->url() === 'http://winnow-api:8000/api/v1/submissions'
            && $request['metadata']['submission_id'] === $measurement->winnow_submission_id
            && $request['metadata']['entity_id'] === $tree->id
            && $request['metadata']['measurement_id'] === $measurement->id
            && $request['payload']['step_length_measured'] === true
            && $request['payload']['measurement']['height'] === 18.5
            && count($request['payload']['photos']) === 2;
    });
});

test('storing a measurement handles synchronous auto_approved response cleanly', function () {
    Storage::fake('public');
    [$user, $tree] = createSubmissionContext();
    $user->forceFill(['trust_level' => 85])->save();
    $user->syncRoles(['Expert']);

    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => function (Request $request) {
            return Http::response(
                fakeWinnowScoringResponse(
                    submissionId: $request['metadata']['submission_id'],
                    treeId: $request['metadata']['entity_id'],
                    measurementId: $request['metadata']['measurement_id'],
                    status: 'approved',
                    score: 88.25,
                ),
                201,
            );
        },
    ]);

    $response = $this->actingAs($user)->post("/trees/{$tree->id}/measurements", [
        'trunk_diameter' => 48,
        'height' => 24.0,
        'inclination' => 3,
        'step_length_measured' => true,
        'photos' => fakeUniquePhotos(),
    ]);

    $response
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('success', 'Measurement saved and automatically approved (Confidence Score: 88.3%).');

    $measurement = TreeMeasurement::firstOrFail();

    expect($measurement->validation_status)->toBe(ValidationStatus::Approved)
        ->and($measurement->confidence_score)->toBe(88.25)
        ->and($measurement->winnow_status_updated_at)->toBeNull();
});

test('storing a measurement requires step_length_measured boolean', function () {
    Storage::fake('public');
    [$user, $tree] = createSubmissionContext();
    Http::fake();

    $response = $this->actingAs($user)->post("/trees/{$tree->id}/measurements", [
        'trunk_diameter' => 40,
        'height' => 15.0,
        'inclination' => 5,
        'photos' => fakeUniquePhotos(),
    ]);

    $response->assertSessionHasErrors('step_length_measured');
    expect(TreeMeasurement::count())->toBe(0);
    Http::assertNothingSent();
});

test('gracefully degrades when Winnow is unavailable while keeping local measurement and submission UUID', function () {
    Storage::fake('public');
    [$user, $tree] = createSubmissionContext();

    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => fn () => throw new ConnectionException('Connection timed out'),
    ]);

    $response = $this->actingAs($user)->post("/trees/{$tree->id}/measurements", [
        'trunk_diameter' => 36,
        'height' => 16.25,
        'inclination' => 7,
        'step_length_measured' => false,
        'photos' => fakeUniquePhotos(),
    ]);

    $response
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('warning');

    $measurement = TreeMeasurement::with('treePhotos')->firstOrFail();

    expect($measurement->validation_status)->toBe(ValidationStatus::Unsubmitted)
        ->and($measurement->winnow_submission_id)->not->toBeNull()
        ->and(Str::isUuid($measurement->winnow_submission_id))->toBeTrue()
        ->and($measurement->confidence_score)->toBeNull()
        ->and($measurement->winnow_status_updated_at)->toBeNull()
        ->and($measurement->step_length_measured)->toBeFalse()
        ->and($measurement->treePhotos)->toHaveCount(2);
});

test('maps RFC 9457 422 WinnowValidationException cleanly without crashing', function () {
    Storage::fake('public');
    [$user, $tree] = createSubmissionContext();

    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => Http::response([
            'type' => 'https://winnow.example.com/errors/validation-error',
            'title' => 'Payload Validation Failed',
            'status' => 422,
            'detail' => 'Stage 1 validation failed: 1 error(s) in payload.',
            'errors' => [
                [
                    'field' => 'payload.measurement.height',
                    'message' => 'Input should be greater than 0',
                    'type' => 'greater_than',
                ],
            ],
        ], 422, ['Content-Type' => 'application/problem+json']),
    ]);

    $response = $this->actingAs($user)->post("/trees/{$tree->id}/measurements", [
        'trunk_diameter' => 36,
        'height' => 16.25,
        'inclination' => 7,
        'step_length_measured' => true,
        'photos' => fakeUniquePhotos(),
    ]);

    $response
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('error', 'Measurement saved locally, but validation failed: Height: Input should be greater than 0')
        ->assertSessionHasErrors(['height' => 'Input should be greater than 0']);

    $measurement = TreeMeasurement::firstOrFail();

    expect($measurement->validation_status)->toBe(ValidationStatus::Unsubmitted)
        ->and($measurement->winnow_submission_id)->not->toBeNull();
});

test('orphaned duplicate trees.trees resource routes are removed', function () {
    expect(Route::has('trees.trees.index'))->toBeFalse()
        ->and(Route::has('trees.show'))->toBeTrue()
        ->and(Route::has('trees.measurements.store'))->toBeTrue();
});
