<?php

use App\Enums\ValidationStatus;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Models\User;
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

function createMeasurementFixture(
    User $owner,
    ValidationStatus $status = ValidationStatus::PendingReview,
    ?string $submissionId = null,
    bool $withSubmissionId = true,
): array {
    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();

    $tree = Tree::factory()->create([
        'user_id' => $owner->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $measurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $owner->id,
        'height' => 22.0,
        'inclination' => 4,
        'trunk_diameter' => 48,
        'step_length_measured' => true,
        'winnow_submission_id' => $withSubmissionId ? ($submissionId ?? (string) Str::uuid()) : null,
        'validation_status' => $status,
        'confidence_score' => $status === ValidationStatus::Unsubmitted ? null : 65.0,
    ]);

    return [$tree, $measurement];
}

function fakeTransitionScoringResponse(Tree $tree, TreeMeasurement $measurement, string $status, string $reason): array
{
    return [
        'submission_id' => $measurement->winnow_submission_id,
        'project_slug' => 'tree-app',
        'entity_type' => 'tree',
        'entity_id' => $tree->id,
        'measurement_id' => $measurement->id,
        'ledger_entry_id' => (string) Str::uuid(),
        'created_at' => '2026-12-18T19:00:00Z',
        'status' => $status,
        'supersedes' => null,
        'supersede_reason' => $reason,
        'trust_delta' => 0,
        'confidence_score' => 65.0,
        'breakdown' => [],
        'required_validations' => [],
        'thresholds' => ['auto_approve_min' => 80, 'manual_review_min' => 20],
        'votes' => [],
    ];
}

test('owner can withdraw their own pending_review measurement and leaves winnow_status_updated_at null', function () {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);

    [$tree, $measurement] = createMeasurementFixture($owner, ValidationStatus::PendingReview);
    $submissionId = $measurement->winnow_submission_id;

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/withdraw" => Http::response(
            fakeTransitionScoringResponse($tree, $measurement, 'voided', 'deleted'),
            200,
        ),
    ]);

    $this->actingAs($owner)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/withdraw")
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('success', 'Measurement withdrawn successfully.');

    expect($measurement->fresh()->validation_status)->toBe(ValidationStatus::Voided)
        ->and($measurement->fresh()->winnow_status_updated_at)->toBeNull();

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && $request->url() === "http://winnow-api:8000/api/v1/submissions/{$submissionId}/withdraw"
        && $request->data() === []);
});

test('non-owners including Expert, Admin, and Super Admin receive 403 when attempting withdraw', function (string $role) {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, ValidationStatus::PendingReview);

    $otherUser = User::factory()->create();
    $otherUser->syncRoles([$role]);

    Http::fake();

    $this->actingAs($otherUser)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/withdraw")
        ->assertForbidden();

    Http::assertNothingSent();
})->with(['User', 'Expert', 'Admin', 'Super Admin']);

test('owner receives 403 when attempting to withdraw non-pending measurements', function (ValidationStatus $status) {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, $status);

    Http::fake();

    $this->actingAs($owner)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/withdraw")
        ->assertForbidden();

    Http::assertNothingSent();
})->with([
    'approved' => ValidationStatus::Approved,
    'rejected' => ValidationStatus::Rejected,
    'voided' => ValidationStatus::Voided,
    'unsubmitted' => ValidationStatus::Unsubmitted,
]);

test('withdraw handles 409 already-finalized from Winnow cleanly', function () {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, ValidationStatus::PendingReview);

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$measurement->winnow_submission_id}/withdraw" => Http::response([
            'type' => '/errors/already-finalized',
            'title' => 'Submission Already Finalized',
            'status' => 409,
            'detail' => 'Cannot withdraw a finalized submission.',
        ], 409, ['Content-Type' => 'application/problem+json']),
    ]);

    $this->actingAs($owner)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/withdraw")
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('warning', 'This measurement has already been finalized and can no longer be withdrawn.');
});

test('Admin and Super Admin can override both pending and already-finalized measurements', function (string $role, string $expectedAuditRole, ValidationStatus $initialStatus, string $vote, ValidationStatus $expectedStatus) {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, $initialStatus);
    $submissionId = $measurement->winnow_submission_id;

    $admin = User::factory()->create();
    $admin->forceFill(['trust_level' => 100])->save();
    $admin->syncRoles([$role]);

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/override" => Http::response(
            fakeTransitionScoringResponse($tree, $measurement, $expectedStatus->value, 'admin_overwrite'),
            200,
        ),
    ]);

    $this->actingAs($admin)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/override", [
            'vote' => $vote,
            'note' => 'Moderation review override',
        ])
        ->assertRedirect(route('trees.show', $tree->id))
        ->assertSessionHas('success', "Admin override applied: measurement status set to {$expectedStatus->value}.");

    expect($measurement->fresh()->validation_status)->toBe($expectedStatus)
        ->and($measurement->fresh()->winnow_status_updated_at)->toBeNull();

    Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
        && $request->url() === "http://winnow-api:8000/api/v1/submissions/{$submissionId}/override"
        && $request['user_id'] === $admin->id
        && $request['vote'] === $vote
        && $request['user_role'] === $expectedAuditRole
        && $request['note'] === 'Moderation review override');
})->with([
    'Admin approves pending' => ['Admin', 'admin', ValidationStatus::PendingReview, 'approve', ValidationStatus::Approved],
    'Admin reverses approved to rejected' => ['Admin', 'admin', ValidationStatus::Approved, 'reject', ValidationStatus::Rejected],
    'Super Admin voids rejected' => ['Super Admin', 'super_admin', ValidationStatus::Rejected, 'voided', ValidationStatus::Voided],
]);

test('User and Expert receive 403 when attempting admin override', function (string $role) {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, ValidationStatus::PendingReview);

    $actor = User::factory()->create();
    $actor->syncRoles([$role]);

    Http::fake();

    $this->actingAs($actor)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/override", [
            'vote' => 'approve',
        ])
        ->assertForbidden();

    Http::assertNothingSent();
})->with(['User', 'Expert']);

test('Admin and Super Admin receive 403 when attempting override on unsubmitted measurements', function (string $role, bool $withSubmissionId) {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, ValidationStatus::Unsubmitted, withSubmissionId: $withSubmissionId);

    $admin = User::factory()->create();
    $admin->syncRoles([$role]);

    Http::fake();

    $this->actingAs($admin)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/override", [
            'vote' => 'approve',
        ])
        ->assertForbidden();

    Http::assertNothingSent();
})->with([
    'Admin without submission_id' => ['Admin', false],
    'Admin on unsubmitted with pre-generated submission_id' => ['Admin', true],
    'Super Admin without submission_id' => ['Super Admin', false],
    'Super Admin on unsubmitted with pre-generated submission_id' => ['Super Admin', true],
]);

test('trees/show exposes accurate can_withdraw and can_override capability flags', function () {
    $owner = User::factory()->create();
    $owner->syncRoles(['User']);
    [$tree, $measurement] = createMeasurementFixture($owner, ValidationStatus::PendingReview);

    $this->actingAs($owner)
        ->get("/trees/{$tree->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('measurements.data.0.can_withdraw', true)
            ->where('measurements.data.0.can_override', false)
        );

    $admin = User::factory()->create();
    $admin->syncRoles(['Admin']);

    $this->actingAs($admin)
        ->get("/trees/{$tree->id}?view=qa")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('isQaView', true)
            ->where('measurements.data.0.can_withdraw', false)
            ->where('measurements.data.0.can_override', true)
        );
});
