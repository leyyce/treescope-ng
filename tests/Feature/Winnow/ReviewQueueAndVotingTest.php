<?php

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use App\Models\TreeSpecies;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('winnow.base_url', 'http://winnow-api:8000');
    config()->set('winnow.api_key', 'wnw_test_secret_key');
    config()->set('winnow.project_slug', 'tree-app');
    config()->set('winnow.timeout_seconds', 5);
});

function createPendingMeasurementWithPhotos(User $author, ?string $submissionId = null): array
{
    $species = TreeSpecies::factory()->create(['name' => 'Gemeine Fichte']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();

    $tree = Tree::factory()->create([
        'user_id' => $author->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $measurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $author->id,
        'height' => 24.5,
        'inclination' => 5,
        'trunk_diameter' => 52,
        'step_length_measured' => true,
        'note' => 'Clear view from path',
        'winnow_submission_id' => $submissionId ?? (string) Str::uuid(),
        'validation_status' => ValidationStatus::PendingReview,
        'confidence_score' => 62.5,
    ]);

    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $author->id,
        'path' => 'tree-photos/examples/Tree1.jpg',
        'note' => 'Full tree',
    ]);
    TreePhoto::create([
        'tree_measurement_id' => $measurement->id,
        'user_id' => $author->id,
        'path' => 'tree-photos/examples/Tree2.jpg',
        'note' => 'Trunk',
    ]);

    return [$tree, $measurement];
}

test('review queue passes exact reviewer params to Winnow, hydrates measurements in batch, detects current user vote, and skips deleted measurements', function () {
    $reviewer = User::factory()->create();
    $reviewer->forceFill(['trust_level' => 55])->save();
    $reviewer->syncRoles(['User']);

    $author = User::factory()->create(['username' => 'ForestCitizen']);
    $author->syncRoles(['User']);

    [$tree, $measurement] = createPendingMeasurementWithPhotos($author);
    $deletedMeasurementId = (string) Str::uuid();
    $deletedSubmissionId = (string) Str::uuid();

    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::response([
            'tasks' => [
                [
                    'submission_id' => $measurement->winnow_submission_id,
                    'project_slug' => 'tree-app',
                    'entity_type' => 'tree',
                    'entity_id' => $tree->id,
                    'measurement_id' => $measurement->id,
                    'confidence_score' => 62.5,
                    'review_tiers' => [
                        [
                            'threshold_score' => 2,
                            'role_configs' => ['citizen' => ['weight' => 1, 'min_trust' => 30]],
                            'default_config' => null,
                            'blocked_roles' => ['guest'],
                            'review_tier' => 'peer_review',
                        ],
                    ],
                    'votes' => [
                        [
                            'user_id' => $reviewer->id,
                            'user_role' => 'citizen',
                            'vote' => 'approve',
                            'is_override' => false,
                            'note' => 'Looks plausible',
                            'created_at' => '2026-12-18T18:00:00Z',
                        ],
                    ],
                    'submitted_at' => '2026-12-18T17:30:00Z',
                ],
                [
                    'submission_id' => $deletedSubmissionId,
                    'project_slug' => 'tree-app',
                    'entity_type' => 'tree',
                    'entity_id' => (string) Str::uuid(),
                    'measurement_id' => $deletedMeasurementId,
                    'confidence_score' => 45.0,
                    'review_tiers' => [],
                    'votes' => [],
                    'submitted_at' => '2026-12-18T17:00:00Z',
                ],
            ],
            'total' => 2,
            'page' => 2,
            'per_page' => 10,
            'available_tiers' => ['community_review', 'peer_review'],
        ], 200),
    ]);

    $this->actingAs($reviewer)
        ->get('/reviews?page=2&per_page=10&review_tier=peer_review')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reviews/index')
            ->where('serviceUnavailable', false)
            ->where('reviewerContext.trust_level', 55)
            ->where('reviewerContext.winnow_role', 'citizen')
            ->where('selectedTier', 'peer_review')
            ->where('availableTiers', ['community_review', 'peer_review'])
            ->where('tasks.total', 2)
            ->where('tasks.current_page', 2)
            ->where('tasks.per_page', 10)
            ->has('tasks.data', 1)
            ->where('tasks.data.0.submission_id', $measurement->winnow_submission_id)
            ->where('tasks.data.0.measurement.id', $measurement->id)
            ->where('tasks.data.0.measurement.tree.tree_species.name', 'Gemeine Fichte')
            ->where('tasks.data.0.current_user_vote.vote', 'approve')
            ->has('tasks.data.0.measurement.tree_photos', 2)
        );

    Http::assertSent(function (Request $request) use ($reviewer) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'GET'
            && str_starts_with($request->url(), 'http://winnow-api:8000/api/v1/tasks/available')
            && $query['project_slug'] === 'tree-app'
            && $query['user_trust'] === '55'
            && $query['user_role'] === 'citizen'
            && $query['user_id'] === $reviewer->id
            && $query['entity_type'] === 'tree'
            && $query['page'] === '2'
            && $query['per_page'] === '10'
            && $query['review_tier'] === 'peer_review';
    });
});

test('review queue renders empty state cleanly for low-trust citizens and pure admins', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['trust_level' => 100])->save();
    $admin->syncRoles(['Admin']);

    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::response([
            'tasks' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 12,
        ], 200),
    ]);

    $this->actingAs($admin)
        ->get('/reviews')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reviews/index')
            ->where('serviceUnavailable', false)
            ->where('reviewerContext.winnow_role', 'guest')
            ->has('tasks.data', 0)
            ->where('availableTiers', [])
        );
});

test('review queue degrades gracefully when Winnow is unavailable', function () {
    $user = User::factory()->create();
    $user->syncRoles(['User']);

    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => fn () => throw new ConnectionException('Connection refused'),
    ]);

    $this->actingAs($user)
        ->get('/reviews')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reviews/index')
            ->where('serviceUnavailable', true)
            ->has('tasks.data', 0)
            ->where('availableTiers', [])
        );
});

test('casting a vote handles non-finalizing and finalizing responses without modifying winnow_status_updated_at', function () {
    $reviewer = User::factory()->create();
    $reviewer->forceFill(['trust_level' => 85])->save();
    $reviewer->syncRoles(['Expert']);

    $author = User::factory()->create();
    [$tree, $measurement] = createPendingMeasurementWithPhotos($author);
    $submissionId = $measurement->winnow_submission_id;

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/votes" => Http::sequence()
            ->push([
                'submission_id' => $submissionId,
                'vote_registered' => true,
                'current_votes' => ['approve' => 1, 'reject' => 0],
                'threshold_met' => false,
                'final_status' => null,
                'message' => 'Awaiting additional votes.',
            ], 201)
            ->push([
                'submission_id' => $submissionId,
                'vote_registered' => true,
                'current_votes' => ['approve' => 2, 'reject' => 0],
                'threshold_met' => true,
                'final_status' => 'approved',
                'message' => 'Threshold reached.',
            ], 201),
    ]);

    // 1. Non-finalizing vote (threshold_met = false)
    $this->actingAs($reviewer)
        ->from('/reviews')
        ->post("/reviews/{$submissionId}/votes", [
            'vote' => 'approve',
            'note' => 'Clear trunk shot',
        ])
        ->assertRedirect('/reviews')
        ->assertSessionHas('success', 'Vote recorded (Approve: 1, Reject: 0). Awaiting additional votes.');

    expect($measurement->fresh()->validation_status)->toBe(ValidationStatus::PendingReview)
        ->and($measurement->fresh()->winnow_status_updated_at)->toBeNull();

    // 2. Finalizing vote (threshold_met = true, final_status = approved)
    $this->actingAs($reviewer)
        ->from('/reviews')
        ->post("/reviews/{$submissionId}/votes", [
            'vote' => 'approve',
        ])
        ->assertRedirect('/reviews')
        ->assertSessionHas('success', 'Vote recorded — submission finalized as approved (Approve: 2, Reject: 0).');

    expect($measurement->fresh()->validation_status)->toBe(ValidationStatus::Approved)
        ->and($measurement->fresh()->winnow_status_updated_at)->toBeNull();

    Http::assertSent(function (Request $request) use ($reviewer, $submissionId) {
        return $request->method() === 'POST'
            && $request->url() === "http://winnow-api:8000/api/v1/submissions/{$submissionId}/votes"
            && $request['user_id'] === $reviewer->id
            && $request['user_trust_level'] === 85
            && $request['user_role'] === 'expert'
            && $request['vote'] === 'approve';
    });
});

test('voting rejects voided in Laravel validation before calling Winnow', function () {
    $reviewer = User::factory()->create();
    $reviewer->syncRoles(['Expert']);
    $submissionId = (string) Str::uuid();
    Http::fake();

    $this->actingAs($reviewer)
        ->from('/reviews')
        ->post("/reviews/{$submissionId}/votes", [
            'vote' => 'voided',
        ])
        ->assertRedirect('/reviews')
        ->assertSessionHasErrors('vote');

    Http::assertNothingSent();
});

test('voting handles RFC 9457 403 not-eligible and 409 already-finalized cleanly', function () {
    $reviewer = User::factory()->create();
    $reviewer->syncRoles(['User']);
    $submissionId = (string) Str::uuid();

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/votes" => Http::sequence()
            ->push([
                'type' => '/errors/not-eligible',
                'title' => 'Reviewer Not Eligible',
                'status' => 403,
                'detail' => 'Self-voting on your own submission is not allowed.',
            ], 403, ['Content-Type' => 'application/problem+json'])
            ->push([
                'type' => '/errors/already-finalized',
                'title' => 'Submission Already Finalized',
                'status' => 409,
                'detail' => 'Submission is already approved.',
            ], 409, ['Content-Type' => 'application/problem+json']),
    ]);

    $this->actingAs($reviewer)
        ->from('/reviews')
        ->post("/reviews/{$submissionId}/votes", ['vote' => 'approve'])
        ->assertRedirect('/reviews')
        ->assertSessionHas('error', 'Self-voting on your own submission is not allowed.');

    $this->actingAs($reviewer)
        ->from('/reviews')
        ->post("/reviews/{$submissionId}/votes", ['vote' => 'reject'])
        ->assertRedirect('/reviews')
        ->assertSessionHas('warning', 'This submission has already been finalized and can no longer be voted on.');
});
