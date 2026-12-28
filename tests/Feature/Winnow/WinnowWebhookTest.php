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
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

beforeEach(function () {
    config()->set('winnow.project_slug', 'tree-app');
    $this->seed(TrustLevelSeeder::class);
});

function createWebhookFixture(int $initialTrustLevel = 25, ValidationStatus $initialStatus = ValidationStatus::PendingReview, ?string $submissionId = null): array
{
    $user = User::factory()->create();
    $user->forceFill(['trust_level' => $initialTrustLevel]);
    $user->syncTrustLevelFromScore();
    $user->save();

    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();

    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $measurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $user->id,
        'height' => 21.5,
        'inclination' => 4,
        'trunk_diameter' => 45,
        'step_length_measured' => true,
        'winnow_submission_id' => $submissionId ?? (string) Str::uuid(),
        'validation_status' => $initialStatus,
        'confidence_score' => 60.0,
    ]);

    return [$user, $tree, $measurement];
}

function makeWebhookPayload(User $user, Tree $tree, TreeMeasurement $measurement, array $overrides = []): array
{
    return array_merge([
        'event_id' => (string) Str::uuid(),
        'event_type' => 'submission.approved',
        'occurred_at' => '2026-12-18T18:30:00.123456Z',
        'project_slug' => 'tree-app',
        'submission_id' => $measurement->winnow_submission_id ?? (string) Str::uuid(),
        'entity_type' => 'tree',
        'entity_id' => $tree->id,
        'measurement_id' => $measurement->id,
        'user_id' => $user->id,
        'new_status' => 'approved',
        'supersedes' => null,
        'supersede_reason' => 'voting_concluded',
        'trust_delta' => 1,
        'confidence_score' => 72.4,
    ], $overrides);
}

test('accepts stateless webhook POST without login or CSRF token', function () {
    [$user, $tree, $measurement] = createWebhookFixture(initialTrustLevel: 20, initialStatus: ValidationStatus::Unsubmitted);
    $payload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.created',
        'new_status' => 'pending_review',
        'supersede_reason' => null,
        'trust_delta' => 0,
        'confidence_score' => 58.2,
    ]);

    // Explicitly keep CSRF middleware enabled to prove the API route is stateless and CSRF-exempt
    $this->withMiddleware(ValidateCsrfToken::class)
        ->postJson('/api/webhooks/winnow', $payload, [
            'X-Winnow-Event' => 'submission.created',
            'X-Winnow-Delivery' => (string) Str::uuid(),
        ])
        ->assertOk()
        ->assertExactJson(['received' => true]);

    $measurement->refresh();
    expect($measurement->validation_status)->toBe(ValidationStatus::PendingReview)
        ->and($measurement->confidence_score)->toBe(58.2)
        ->and($measurement->winnow_status_updated_at?->equalTo(Carbon::parse('2026-12-18T18:30:00Z')))->toBeTrue()
        ->and(ProcessedWinnowEvent::whereKey($payload['event_id'])->exists())->toBeTrue();
});

test('handles lifecycle events including auto_approved, approved, rejected, and admin_overridden negative reversal', function () {
    [$user, $tree, $measurement] = createWebhookFixture(initialTrustLevel: 74, initialStatus: ValidationStatus::PendingReview);

    // 1. Auto-approved (+1 => 75, crosses Partially Trusted -> Trusted)
    $autoApprovedPayload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.auto_approved',
        'occurred_at' => '2026-12-18T18:00:00Z',
        'new_status' => 'approved',
        'supersede_reason' => 'auto_approve',
        'trust_delta' => 1,
        'confidence_score' => 86.5,
    ]);

    $this->postJson('/api/webhooks/winnow', $autoApprovedPayload)->assertOk();

    $user->refresh()->load('trustLevel');
    $measurement->refresh();

    expect($user->trust_level)->toBe(75)
        ->and($user->trustLevel->name)->toBe(TrustLevel::NAME_TRUSTED)
        ->and($measurement->validation_status)->toBe(ValidationStatus::Approved)
        ->and($measurement->confidence_score)->toBe(86.5);

    // 2. Admin override reversal (approved -> rejected with lineage trust_delta = -4 => 71, drops Trusted -> Partially Trusted)
    $overridePayload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.admin_overridden',
        'occurred_at' => '2026-12-18T18:10:00Z',
        'new_status' => 'rejected',
        'supersede_reason' => 'admin_overwrite',
        'trust_delta' => -4,
        'confidence_score' => 86.5,
    ]);

    $this->postJson('/api/webhooks/winnow', $overridePayload)->assertOk();

    $user->refresh()->load('trustLevel');
    $measurement->refresh();

    expect($user->trust_level)->toBe(71)
        ->and($user->trustLevel->name)->toBe(TrustLevel::NAME_PARTIALLY_TRUSTED)
        ->and($measurement->validation_status)->toBe(ValidationStatus::Rejected);
});

test('clamps trust_level at 0 and 100 and syncs trust_level_id across tier thresholds', function () {
    // Lower bound clamping (2 + (-5) => 0, remains Untrusted)
    [$lowUser, $lowTree, $lowMeasurement] = createWebhookFixture(initialTrustLevel: 2);
    $this->postJson('/api/webhooks/winnow', makeWebhookPayload($lowUser, $lowTree, $lowMeasurement, [
        'event_type' => 'submission.rejected',
        'new_status' => 'rejected',
        'trust_delta' => -5,
    ]))->assertOk();

    $lowUser->refresh()->load('trustLevel');
    expect($lowUser->trust_level)->toBe(0)
        ->and($lowUser->trustLevel->name)->toBe(TrustLevel::NAME_UNTRUSTED);

    // Threshold 29 -> 30 (Untrusted -> Partially Trusted) and back 30 -> 29
    [$midUser, $midTree, $midMeasurement] = createWebhookFixture(initialTrustLevel: 29);
    expect($midUser->trustLevel->name)->toBe(TrustLevel::NAME_UNTRUSTED);

    $this->postJson('/api/webhooks/winnow', makeWebhookPayload($midUser, $midTree, $midMeasurement, [
        'occurred_at' => '2026-12-18T18:00:00Z',
        'trust_delta' => 1,
    ]))->assertOk();

    $midUser->refresh()->load('trustLevel');
    expect($midUser->trust_level)->toBe(30)
        ->and($midUser->trustLevel->name)->toBe(TrustLevel::NAME_PARTIALLY_TRUSTED);

    $this->postJson('/api/webhooks/winnow', makeWebhookPayload($midUser, $midTree, $midMeasurement, [
        'event_type' => 'submission.admin_overridden',
        'occurred_at' => '2026-12-18T18:05:00Z',
        'new_status' => 'rejected',
        'trust_delta' => -1,
    ]))->assertOk();

    $midUser->refresh()->load('trustLevel');
    expect($midUser->trust_level)->toBe(29)
        ->and($midUser->trustLevel->name)->toBe(TrustLevel::NAME_UNTRUSTED);

    // Upper bound clamping (98 + 10 => 100, remains Trusted)
    [$highUser, $highTree, $highMeasurement] = createWebhookFixture(initialTrustLevel: 98);
    $this->postJson('/api/webhooks/winnow', makeWebhookPayload($highUser, $highTree, $highMeasurement, [
        'trust_delta' => 10,
    ]))->assertOk();

    $highUser->refresh()->load('trustLevel');
    expect($highUser->trust_level)->toBe(100)
        ->and($highUser->trustLevel->name)->toBe(TrustLevel::NAME_TRUSTED);
});

test('deduplicates repeated event_id deliveries and applies trust_delta strictly once', function () {
    [$user, $tree, $measurement] = createWebhookFixture(initialTrustLevel: 40);
    $payload = makeWebhookPayload($user, $tree, $measurement, [
        'trust_delta' => 5,
        'confidence_score' => 77.0,
    ]);

    $this->postJson('/api/webhooks/winnow', $payload)
        ->assertOk()
        ->assertExactJson(['received' => true]);

    // Second delivery with identical event_id
    $this->postJson('/api/webhooks/winnow', $payload)
        ->assertOk()
        ->assertExactJson(['received' => true]);

    expect($user->fresh()->trust_level)->toBe(45)
        ->and(ProcessedWinnowEvent::whereKey($payload['event_id'])->count())->toBe(1);
});

test('protects validation_status against out-of-order events while still applying additive trust_delta once', function () {
    [$user, $tree, $measurement] = createWebhookFixture(initialTrustLevel: 50);

    // Newer event arrives first (T2)
    $newerPayload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.approved',
        'occurred_at' => '2026-12-18T19:00:00Z',
        'new_status' => 'approved',
        'trust_delta' => 2,
        'confidence_score' => 81.5,
    ]);

    $this->postJson('/api/webhooks/winnow', $newerPayload)->assertOk();

    // Older event arrives second (T1 < T2) with a distinct event_id and its own trust_delta
    $olderPayload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.created',
        'occurred_at' => '2026-12-18T18:00:00Z',
        'new_status' => 'pending_review',
        'trust_delta' => 1,
        'confidence_score' => 55.0,
    ]);

    $this->postJson('/api/webhooks/winnow', $olderPayload)->assertOk();

    $measurement->refresh();
    $user->refresh();

    // Status, confidence score, and timestamp from T2 are preserved; additive trust_delta from both events applied once each
    expect($measurement->validation_status)->toBe(ValidationStatus::Approved)
        ->and($measurement->confidence_score)->toBe(81.5)
        ->and($measurement->winnow_status_updated_at?->equalTo(Carbon::parse('2026-12-18T19:00:00Z')))->toBeTrue()
        ->and($user->trust_level)->toBe(53);
});

test('protects newer active submission from stale submission.superseded and submission.reclassified events', function () {
    $activeSubmissionId = (string) Str::uuid();
    $oldSubmissionId = (string) Str::uuid();

    // Local measurement already points to the newer submission (even with null winnow_status_updated_at from sync 201)
    [$user, $tree, $measurement] = createWebhookFixture(
        initialTrustLevel: 40,
        initialStatus: ValidationStatus::PendingReview,
        submissionId: $activeSubmissionId,
    );

    $supersededPayload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.superseded',
        'occurred_at' => '2026-12-18T18:45:00Z',
        'submission_id' => $oldSubmissionId,
        'new_status' => 'voided',
        'supersede_reason' => 'edited',
        'trust_delta' => 0,
        'confidence_score' => 50.0,
    ]);

    $this->postJson('/api/webhooks/winnow', $supersededPayload)->assertOk();

    $measurement->refresh();
    expect($measurement->winnow_submission_id)->toBe($activeSubmissionId)
        ->and($measurement->validation_status)->toBe(ValidationStatus::PendingReview)
        ->and($measurement->confidence_score)->toBe(60.0);

    // Admin override to voided for the ACTIVE submission_id MUST still take effect
    $overrideVoidPayload = makeWebhookPayload($user, $tree, $measurement, [
        'event_type' => 'submission.admin_overridden',
        'occurred_at' => '2026-12-18T18:50:00Z',
        'submission_id' => $activeSubmissionId,
        'new_status' => 'voided',
        'supersede_reason' => 'admin_overwrite',
        'trust_delta' => 0,
        'confidence_score' => 60.0,
    ]);

    $this->postJson('/api/webhooks/winnow', $overrideVoidPayload)->assertOk();

    expect($measurement->fresh()->validation_status)->toBe(ValidationStatus::Voided);
});

test('returns 200 OK and records event_id gracefully when local measurement or user was hard-deleted', function () {
    [$user, $tree, $measurement] = createWebhookFixture(initialTrustLevel: 30);
    $deletedMeasurementId = $measurement->id;
    $submissionId = $measurement->winnow_submission_id;

    // 1. Hard-delete measurement, keep user
    $measurement->delete();

    $payloadMissingMeasurement = [
        'event_id' => (string) Str::uuid(),
        'event_type' => 'submission.approved',
        'occurred_at' => '2026-12-18T18:30:00Z',
        'project_slug' => 'tree-app',
        'submission_id' => $submissionId,
        'entity_type' => 'tree',
        'entity_id' => $tree->id,
        'measurement_id' => $deletedMeasurementId,
        'user_id' => $user->id,
        'new_status' => 'approved',
        'supersedes' => null,
        'supersede_reason' => 'voting_concluded',
        'trust_delta' => 2,
        'confidence_score' => 70.0,
    ];

    $this->postJson('/api/webhooks/winnow', $payloadMissingMeasurement)
        ->assertOk()
        ->assertExactJson(['received' => true]);

    expect(ProcessedWinnowEvent::whereKey($payloadMissingMeasurement['event_id'])->exists())->toBeTrue()
        ->and($user->fresh()->trust_level)->toBe(32);

    // 2. Hard-delete user too (cascades tree)
    $deletedUserId = $user->id;
    $user->delete();

    $payloadMissingBoth = [
        ...$payloadMissingMeasurement,
        'event_id' => (string) Str::uuid(),
        'user_id' => $deletedUserId,
        'trust_delta' => -3,
    ];

    $this->postJson('/api/webhooks/winnow', $payloadMissingBoth)
        ->assertOk()
        ->assertExactJson(['received' => true]);

    expect(ProcessedWinnowEvent::whereKey($payloadMissingBoth['event_id'])->exists())->toBeTrue();
});

test('returns 422 JSON for invalid payloads, naive timestamps, or foreign project_slug even without Accept JSON header', function () {
    [$user, $tree, $measurement] = createWebhookFixture();

    // Foreign project_slug (sent via raw post without Accept: application/json header)
    $foreignSlugPayload = makeWebhookPayload($user, $tree, $measurement, [
        'project_slug' => 'foreign-project',
    ]);

    $this->post('/api/webhooks/winnow', $foreignSlugPayload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('project_slug');

    // Naive timestamp without timezone offset
    $naiveTimestampPayload = makeWebhookPayload($user, $tree, $measurement, [
        'occurred_at' => '2026-12-18T18:30:00',
    ]);

    $this->postJson('/api/webhooks/winnow', $naiveTimestampPayload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('occurred_at');

    // Invalid status ('unsubmitted' is never emitted by Winnow)
    $invalidStatusPayload = makeWebhookPayload($user, $tree, $measurement, [
        'new_status' => 'unsubmitted',
    ]);

    $this->postJson('/api/webhooks/winnow', $invalidStatusPayload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('new_status');

    // Missing required fields
    $this->postJson('/api/webhooks/winnow', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'event_id',
            'event_type',
            'occurred_at',
            'project_slug',
            'submission_id',
            'measurement_id',
            'user_id',
            'new_status',
            'trust_delta',
            'confidence_score',
        ]);
});
