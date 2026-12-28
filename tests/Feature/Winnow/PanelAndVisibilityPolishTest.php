<?php

use App\Enums\ValidationStatus;
use App\Models\Role;
use App\Models\Tree;
use App\Models\TreeCondition;
use App\Models\TreeLocationConfidence;
use App\Models\TreeMeasurement;
use App\Models\TreeSpecies;
use App\Models\TrustLevel;
use App\Models\User;
use Database\Seeders\TrustLevelSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config()->set('winnow.base_url', 'http://winnow-api:8000');
    config()->set('winnow.api_key', 'wnw_test_secret_key');
    config()->set('winnow.project_slug', 'tree-app');
    $this->seed(TrustLevelSeeder::class);
});

test('trees/show separates Citizen View from QA View and matches eligible Winnow tasks by entity_id and measurement_id', function () {
    $viewer = User::factory()->create();
    $viewer->forceFill(['trust_level' => 55])->save();
    $viewer->syncRoles(['User']);

    $other = User::factory()->create();
    $other->syncRoles(['User']);

    $expert = User::factory()->create();
    $expert->forceFill(['trust_level' => 85])->save();
    $expert->syncRoles(['Expert']);

    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();

    $tree = Tree::factory()->create([
        'user_id' => $other->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $otherApproved = TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $other->id,
        'height' => 22.0, 'inclination' => 4, 'trunk_diameter' => 46,
        'step_length_measured' => true, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::Approved, 'confidence_score' => 84.0,
    ]);

    $otherPending = TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $other->id,
        'height' => 19.0, 'inclination' => 8, 'trunk_diameter' => 38,
        'step_length_measured' => false, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::PendingReview, 'confidence_score' => 52.0,
    ]);

    $otherRejected = TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $other->id,
        'height' => 2.0, 'inclination' => 60, 'trunk_diameter' => 5,
        'step_length_measured' => false, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::Rejected, 'confidence_score' => 11.0,
    ]);

    $ownPending = TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $viewer->id,
        'height' => 21.0, 'inclination' => 5, 'trunk_diameter' => 44,
        'step_length_measured' => true, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::PendingReview, 'confidence_score' => 60.0,
    ]);

    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::sequence()
            // 1. Citizen with no eligible tasks on this tree
            ->push(['tasks' => [], 'total' => 0, 'page' => 1, 'per_page' => 100, 'available_tiers' => []], 200)
            // 2. Citizen cannot force QA view (?view=qa ignored), and gets eligible pending measurement via entity_id
            ->push([
                'tasks' => [[
                    'submission_id' => $otherPending->winnow_submission_id,
                    'project_slug' => 'tree-app',
                    'entity_type' => 'tree',
                    'entity_id' => $tree->id,
                    'measurement_id' => $otherPending->id,
                    'confidence_score' => 52.0,
                    'review_tiers' => [['review_tier' => 'peer_review', 'threshold_score' => 2, 'blocked_roles' => ['guest']]],
                    'votes' => [],
                    'submitted_at' => '2026-12-18T17:00:00Z',
                ]],
                'total' => 1, 'page' => 1, 'per_page' => 100, 'available_tiers' => ['peer_review'],
            ], 200)
            // 3. Expert in Citizen mode (/trees/{id} without ?view=qa)
            ->push(['tasks' => [], 'total' => 0, 'page' => 1, 'per_page' => 100, 'available_tiers' => []], 200)
            // 4. Expert in QA mode (/trees/{id}?view=qa) -> exact measurement_id[] query
            ->push([
                'tasks' => [[
                    'submission_id' => $otherPending->winnow_submission_id,
                    'project_slug' => 'tree-app',
                    'entity_type' => 'tree',
                    'entity_id' => $tree->id,
                    'measurement_id' => $otherPending->id,
                    'confidence_score' => 52.0,
                    'review_tiers' => [['review_tier' => 'expert_review', 'threshold_score' => 1, 'blocked_roles' => ['guest']]],
                    'votes' => [],
                    'submitted_at' => '2026-12-18T17:00:00Z',
                ]],
                'total' => 1, 'page' => 1, 'per_page' => 20, 'available_tiers' => ['expert_review'],
            ], 200),
    ]);

    // 1. Regular user without eligible review tasks sees ONLY otherApproved + ownPending (2 total)
    $this->actingAs($viewer)
        ->get("/trees/{$tree->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('isQaView', false)
            ->where('canAccessQaView', false)
            ->has('measurements.data', 2)
        );

    // 2. Regular user cannot escalate to QA view, but DOES see otherPending when Winnow marks them eligible via entity_id
    $this->actingAs($viewer)
        ->get("/trees/{$tree->id}?view=qa")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('isQaView', false)
            ->has('measurements.data', 3)
        );

    // 3. Expert browsing default Citizen route sees Citizen mode (only otherApproved), with canAccessQaView=true
    $this->actingAs($expert)
        ->get("/trees/{$tree->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('isQaView', false)
            ->where('canAccessQaView', true)
            ->has('measurements.data', 1)
        );

    // 4. Expert in QA mode sees all 4 measurements, inline review_task for eligible pending item, and sends repeated measurement_id params
    $this->actingAs($expert)
        ->get("/trees/{$tree->id}?view=qa")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('isQaView', true)
            ->has('measurements.data', 4)
        );

    // 5. Status filter implicitly activates QA mode for Experts (no Winnow call needed when filtering rejected)
    $this->actingAs($expert)
        ->get("/trees/{$tree->id}?status=rejected")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('trees/show')
            ->where('isQaView', true)
            ->where('statusFilter', 'rejected')
            ->has('measurements.data', 1)
            ->where('measurements.data.0.id', $otherRejected->id)
        );

    // Verify repeated `measurement_id=` FastAPI query serialization (not bracket notation `measurement_id[0]=`)
    Http::assertSent(function (Request $request) use ($otherPending, $ownPending) {
        $rawQuery = (string) parse_url($request->url(), PHP_URL_QUERY);

        return str_contains($rawQuery, "measurement_id={$otherPending->id}")
            && str_contains($rawQuery, "measurement_id={$ownPending->id}")
            && ! str_contains($rawQuery, 'measurement_id%5B');
    });

    expect($otherApproved->id)->not->toBe($otherPending->id);
});

test('citizen tree map and expert QA tree map set distinct modes and default filters', function () {
    $expertOnlyRole = Role::create(['name' => 'ExpertOnly', 'guard_name' => 'web']);
    $expertOnlyRole->givePermissionTo(['access expert panel', 'view tree map']);

    $user = User::factory()->create();
    $user->syncRoles(['ExpertOnly']);

    $admin = User::factory()->create();
    $admin->syncRoles(['Admin']);

    $species = TreeSpecies::factory()->create(['name' => 'Gemeine Fichte']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $user->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $user->id,
        'height' => 25.0, 'inclination' => 3, 'trunk_diameter' => 52,
        'step_length_measured' => true, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::Approved, 'confidence_score' => 84.0,
    ]);

    // Standard /tree-map opens in Citizen mode defaulting to `all`
    $this->actingAs($user)
        ->get('/tree-map')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/map-view')
            ->where('isQaMode', false)
            ->where('defaultFilter', 'all')
            ->has('trees', 1)
            ->where('trees.0.approved_measurements_count', 1)
        );

    // Dedicated /expert/tree-map opens in QA mode defaulting to `unverified`
    $this->actingAs($user)
        ->get('/expert/tree-map')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/map-view')
            ->where('isQaMode', true)
            ->where('defaultFilter', 'unverified')
            ->has('trees', 1)
        );

    // Admin can access QA map via /tree-map?mode=qa without needing `access expert panel`
    $this->actingAs($admin)
        ->get('/tree-map?mode=qa')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/map-view')
            ->where('isQaMode', true)
            ->where('defaultFilter', 'unverified')
        );
});

test('measurement audit endpoint returns Winnow rule breakdown and vote history with resolved usernames and enforces authorization', function () {
    $owner = User::factory()->create(['username' => 'CitizenAuthor']);
    $owner->syncRoles(['User']);

    $unrelatedUser = User::factory()->create();
    $unrelatedUser->syncRoles(['User']);

    $expert = User::factory()->create(['username' => 'ForestExpert']);
    $expert->syncRoles(['Expert']);

    $admin = User::factory()->create(['username' => 'ChiefAdmin']);
    $admin->syncRoles(['Admin']);

    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $owner->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $submissionId = (string) Str::uuid();
    $measurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $owner->id,
        'height' => 23.0,
        'inclination' => 5,
        'trunk_diameter' => 45,
        'step_length_measured' => true,
        'winnow_submission_id' => $submissionId,
        'validation_status' => ValidationStatus::Approved,
        'confidence_score' => 76.5,
    ]);

    $unsubmitted = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $owner->id,
        'height' => 20.0,
        'inclination' => 4,
        'trunk_diameter' => 40,
        'step_length_measured' => false,
        'winnow_submission_id' => null,
        'validation_status' => ValidationStatus::Unsubmitted,
    ]);

    Http::fake([
        "http://winnow-api:8000/api/v1/results/{$submissionId}" => Http::sequence()
            ->push([
                'submission_id' => $submissionId,
                'project_slug' => 'tree-app',
                'entity_type' => 'tree',
                'entity_id' => $tree->id,
                'measurement_id' => $measurement->id,
                'ledger_entry_id' => (string) Str::uuid(),
                'created_at' => '2026-12-18T18:00:00Z',
                'status' => 'approved',
                'supersedes' => null,
                'supersede_reason' => 'admin_overwrite',
                'trust_delta' => 5,
                'confidence_score' => 76.5,
                'breakdown' => [
                    [
                        'rule' => 'species_plausibility',
                        'weight' => 0.4,
                        'score' => 0.9,
                        'weighted_score' => 36.0,
                        'details' => 'Within 0.5 standard deviations of species mean.',
                    ],
                ],
                'required_validations' => [
                    ['review_tier' => 'peer_review', 'threshold_score' => 2, 'blocked_roles' => ['guest']],
                ],
                'thresholds' => ['auto_approve_min' => 80, 'manual_review_min' => 20],
                'votes' => [
                    [
                        'user_id' => $admin->id,
                        'user_role' => 'admin',
                        'vote' => 'approve',
                        'is_override' => true,
                        'note' => 'Verified on site.',
                        'created_at' => '2026-12-18T19:00:00Z',
                    ],
                ],
            ], 200)
            ->whenEmpty(fn () => throw new ConnectionException('Winnow offline')),
    ]);

    // Unrelated regular user is forbidden
    $this->actingAs($unrelatedUser)
        ->getJson("/trees/{$tree->id}/measurements/{$measurement->id}/audit")
        ->assertForbidden();

    // Unsubmitted measurement returns 404
    $this->actingAs($expert)
        ->getJson("/trees/{$tree->id}/measurements/{$unsubmitted->id}/audit")
        ->assertNotFound();

    // Expert retrieves breakdown + votes with resolved local username
    $this->actingAs($expert)
        ->getJson("/trees/{$tree->id}/measurements/{$measurement->id}/audit")
        ->assertOk()
        ->assertJsonPath('confidence_score', 76.5)
        ->assertJsonPath('supersede_reason', 'admin_overwrite')
        ->assertJsonPath('breakdown.0.rule', 'species_plausibility')
        ->assertJsonPath('votes.0.username', 'ChiefAdmin')
        ->assertJsonPath('votes.0.is_override', true)
        ->assertJsonPath('votes.0.note', 'Verified on site.');

    // Graceful 503 when Winnow is unavailable
    $this->actingAs($owner)
        ->getJson("/trees/{$tree->id}/measurements/{$measurement->id}/audit")
        ->assertStatus(503);
});

test('regular Admin can update a user trust_level and automatically sync trust_level_id', function () {
    $admin = User::factory()->create();
    $admin->syncRoles(['Admin']);

    $target = User::factory()->create();
    $target->forceFill(['trust_level' => 10]);
    $target->syncTrustLevelFromScore();
    $target->save();
    $target->syncRoles(['User']);

    $this->actingAs($admin)
        ->put("/admin/users/{$target->id}", [
            'username' => $target->username,
            'first_name' => $target->first_name,
            'last_name' => $target->last_name,
            'email' => $target->email,
            'step_length' => 75,
            'trust_level' => 82,
            'roles' => ['User'],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $target->refresh()->load('trustLevel');
    expect($target->trust_level)->toBe(82)
        ->and($target->trustLevel->name)->toBe(TrustLevel::NAME_TRUSTED);
});

test('user and expert dashboards return live trust and validation metrics', function () {
    $citizen = User::factory()->create();
    $citizen->forceFill(['trust_level' => 45]);
    $citizen->syncTrustLevelFromScore();
    $citizen->save();
    $citizen->syncRoles(['User']);

    $expert = User::factory()->create();
    $expert->syncRoles(['Expert']);

    $species = TreeSpecies::factory()->create(['name' => 'Amerikanische Birke']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $citizen->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $citizen->id,
        'height' => 23.0, 'inclination' => 4, 'trunk_diameter' => 45,
        'step_length_measured' => true, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::PendingReview, 'confidence_score' => 58.0,
    ]);

    $this->actingAs($citizen)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('user/dashboard')
            ->where('trust.score', 45)
            ->where('trust.tier', TrustLevel::NAME_PARTIALLY_TRUSTED)
            ->where('stats.measurements_total', 1)
            ->where('stats.pending_review', 1)
            ->has('recentMeasurements', 1)
        );

    $this->actingAs($expert)
        ->get('/expert/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expert/dashboard')
            ->where('stats.pending_review', 1)
            ->where('stats.total_trees', 1)
            ->has('pendingMeasurements', 1)
        );
});

test('review queue flags pure Super Admin as override-only instead of raw guest label', function () {
    $superAdmin = User::factory()->create();
    $superAdmin->forceFill(['trust_level' => 100])->save();
    $superAdmin->syncRoles(['Super Admin']);

    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::response([
            'tasks' => [], 'total' => 0, 'page' => 1, 'per_page' => 12,
        ], 200),
    ]);

    $this->actingAs($superAdmin)
        ->get('/reviews')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reviews/index')
            ->where('reviewerContext.is_admin_override_only', true)
            ->where('reviewerContext.display_role', 'Super Admin')
        );
});

test('citizen view supports approved, pending_review, and mine filters without leaking unauthorized measurements', function () {
    $viewer = User::factory()->create();
    $viewer->forceFill(['trust_level' => 10])->save();
    $viewer->syncRoles(['User']);

    $other = User::factory()->create();
    $other->syncRoles(['User']);

    $species = TreeSpecies::factory()->create(['name' => 'Waldkiefer']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $other->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $otherApproved = TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $other->id,
        'height' => 22.0, 'inclination' => 4, 'trunk_diameter' => 46,
        'step_length_measured' => true, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::Approved, 'confidence_score' => 84.0,
    ]);

    TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $other->id,
        'height' => 19.0, 'inclination' => 8, 'trunk_diameter' => 38,
        'step_length_measured' => false, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::PendingReview, 'confidence_score' => 52.0,
    ]);

    $ownPending = TreeMeasurement::create([
        'tree_id' => $tree->id, 'user_id' => $viewer->id,
        'height' => 21.0, 'inclination' => 5, 'trunk_diameter' => 44,
        'step_length_measured' => true, 'winnow_submission_id' => (string) Str::uuid(),
        'validation_status' => ValidationStatus::PendingReview, 'confidence_score' => 60.0,
    ]);

    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::response([
            'tasks' => [], 'total' => 0, 'page' => 1, 'per_page' => 100, 'available_tiers' => [],
        ], 200),
    ]);

    // Approved filter shows only approved
    $this->actingAs($viewer)
        ->get("/trees/{$tree->id}?filter=approved")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('citizenFilter', 'approved')
            ->has('measurements.data', 1)
            ->where('measurements.data.0.id', $otherApproved->id)
        );

    // Pending filter shows only own pending (does NOT leak otherPending since viewer is not eligible in Winnow)
    $this->actingAs($viewer)
        ->get("/trees/{$tree->id}?filter=pending_review")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('citizenFilter', 'pending_review')
            ->has('measurements.data', 1)
            ->where('measurements.data.0.id', $ownPending->id)
        );

    // Mine filter shows only viewer's own submissions
    $this->actingAs($viewer)
        ->get("/trees/{$tree->id}?filter=mine")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('citizenFilter', 'mine')
            ->has('measurements.data', 1)
            ->where('measurements.data.0.id', $ownPending->id)
        );
});

test('two-layer RBAC enforces validate measurement and override measurement permissions cleanly for custom roles', function () {
    $qaAuditorRole = Role::create(['name' => 'QA Auditor', 'guard_name' => 'web']);
    $qaAuditorRole->givePermissionTo(['access expert panel', 'view tree map', 'view validated tree', 'view unvalidated tree']);

    $modLeadRole = Role::create(['name' => 'Moderation Lead', 'guard_name' => 'web']);
    $modLeadRole->givePermissionTo(['override measurement', 'view tree map', 'view validated tree', 'view unvalidated tree']);

    $qaAuditor = User::factory()->create();
    $qaAuditor->syncRoles(['QA Auditor']);

    $modLead = User::factory()->create();
    $modLead->syncRoles(['Moderation Lead']);

    $owner = User::factory()->create();
    $owner->syncRoles(['User']);

    $species = TreeSpecies::factory()->create(['name' => 'Gemeine Fichte']);
    $condition = TreeCondition::factory()->create();
    $confidence = TreeLocationConfidence::factory()->create();
    $tree = Tree::factory()->create([
        'user_id' => $owner->id,
        'tree_species_id' => $species->id,
        'tree_condition_id' => $condition->id,
        'tree_location_confidence_id' => $confidence->id,
    ]);

    $submissionId = (string) Str::uuid();
    $measurement = TreeMeasurement::create([
        'tree_id' => $tree->id,
        'user_id' => $owner->id,
        'height' => 24.0,
        'inclination' => 4,
        'trunk_diameter' => 48,
        'step_length_measured' => true,
        'winnow_submission_id' => $submissionId,
        'validation_status' => ValidationStatus::PendingReview,
        'confidence_score' => 61.0,
    ]);

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/override" => Http::response([
            'submission_id' => $submissionId,
            'project_slug' => 'tree-app',
            'entity_type' => 'tree',
            'entity_id' => $tree->id,
            'measurement_id' => $measurement->id,
            'ledger_entry_id' => (string) Str::uuid(),
            'created_at' => '2026-12-18T20:00:00Z',
            'status' => 'approved',
            'supersedes' => null,
            'supersede_reason' => 'admin_overwrite',
            'trust_delta' => 5,
            'confidence_score' => 61.0,
            'breakdown' => [],
            'required_validations' => [],
            'thresholds' => ['auto_approve_min' => 80, 'manual_review_min' => 20],
            'votes' => [],
        ], 200),
    ]);

    // QA Auditor gets QA View & audit access, but NO voting and NO override
    $this->actingAs($qaAuditor)
        ->get("/trees/{$tree->id}?view=qa")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isQaView', true)
            ->where('canAccessQaView', true)
            ->where('measurements.data.0.can_view_audit', true)
            ->where('measurements.data.0.can_override', false)
            ->where('measurements.data.0.review_task', null)
        );

    $this->actingAs($qaAuditor)
        ->get('/reviews')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('reviewerContext.can_validate_measurements', false)
            ->has('tasks.data', 0)
        );

    $this->actingAs($qaAuditor)
        ->post("/reviews/{$submissionId}/votes", ['vote' => 'approve'])
        ->assertForbidden();

    $this->actingAs($qaAuditor)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/override", ['vote' => 'approve'])
        ->assertForbidden();

    // Moderation Lead (custom role with `override measurement`, NOT named Admin) CAN access QA map & apply override
    $this->actingAs($modLead)
        ->get('/tree-map?mode=qa')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('isQaMode', true));

    $this->actingAs($modLead)
        ->patch("/trees/{$tree->id}/measurements/{$measurement->id}/override", [
            'vote' => 'approve',
            'note' => 'Verified by moderation lead',
        ])
        ->assertRedirect();

    expect($measurement->fresh()->validation_status)->toBe(ValidationStatus::Approved);
});
