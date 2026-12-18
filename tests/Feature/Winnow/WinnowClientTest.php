<?php

use App\Enums\ValidationStatus;
use App\Services\Winnow\DTOs\SubmissionEnvelope;
use App\Services\Winnow\Enums\OverrideDecision;
use App\Services\Winnow\Enums\VoteDecision;
use App\Services\Winnow\Enums\WinnowRole;
use App\Services\Winnow\Exceptions\WinnowAuthenticationException;
use App\Services\Winnow\Exceptions\WinnowAuthorizationException;
use App\Services\Winnow\Exceptions\WinnowConflictException;
use App\Services\Winnow\Exceptions\WinnowNotEligibleException;
use App\Services\Winnow\Exceptions\WinnowNotFoundException;
use App\Services\Winnow\Exceptions\WinnowUnavailableException;
use App\Services\Winnow\Exceptions\WinnowValidationException;
use App\Services\Winnow\WinnowClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('winnow.base_url', 'http://winnow-api:8000');
    config()->set('winnow.api_key', 'wnw_test_secret_key');
    config()->set('winnow.project_slug', 'tree-app');
    config()->set('winnow.timeout_seconds', 5);
});

function sampleScoringResultPayload(string $status = 'pending_review', ?string $supersedeReason = null): array
{
    return [
        'submission_id' => 'a1111111-1111-4111-8111-111111111111',
        'project_slug' => 'tree-app',
        'entity_type' => 'tree',
        'entity_id' => 'b2222222-2222-4222-8222-222222222222',
        'measurement_id' => 'c3333333-3333-4333-8333-333333333333',
        'ledger_entry_id' => 'f4444444-4444-4444-8444-444444444444',
        'created_at' => '2026-12-15T18:30:01Z',
        'status' => $status,
        'supersedes' => null,
        'supersede_reason' => $supersedeReason,
        'trust_delta' => 0,
        'confidence_score' => 67.5,
        'breakdown' => [
            [
                'rule' => 'height_factor',
                'weight' => 0.25,
                'score' => 0.85,
                'weighted_score' => 21.25,
                'details' => 'Plausible height',
            ],
        ],
        'required_validations' => [
            [
                'threshold_score' => 2,
                'role_configs' => [
                    'citizen' => ['weight' => 1, 'min_trust' => 30],
                    'expert' => ['weight' => 2, 'min_trust' => 0],
                ],
                'default_config' => ['weight' => 1, 'min_trust' => 50],
                'blocked_roles' => ['guest'],
                'review_tier' => 'community_review',
            ],
        ],
        'thresholds' => [
            'auto_approve_min' => 80,
            'manual_review_min' => 20,
        ],
        'votes' => [
            [
                'user_id' => 'e5555555-5555-4555-8555-555555555555',
                'user_role' => 'citizen',
                'vote' => 'approve',
                'is_override' => false,
                'note' => 'Looks accurate',
                'created_at' => '2026-12-15T18:35:00Z',
            ],
        ],
    ];
}

test('health endpoint calls GET /health without X-API-Key header', function () {
    Http::fake([
        'http://winnow-api:8000/health' => Http::response([
            'status' => 'ok',
            'registry_loaded' => true,
        ], 200),
    ]);

    $client = app(WinnowClient::class);
    $health = $client->health();

    expect($health->status)->toBe('ok')
        ->and($health->registryLoaded)->toBeTrue()
        ->and($health->isReady())->toBeTrue()
        ->and($client->isHealthy())->toBeTrue();

    Http::assertSent(function (Request $request) {
        return $request->method() === 'GET'
            && $request->url() === 'http://winnow-api:8000/health'
            && ! $request->hasHeader('X-API-Key')
            && $request->hasHeader('Accept', 'application/json');
    });
});

test('submitMeasurement posts envelope with X-API-Key and parses ScoringResult', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => Http::response(sampleScoringResultPayload(), 201),
    ]);

    $envelope = new SubmissionEnvelope(
        metadata: [
            'project_slug' => 'tree-app',
            'submission_id' => 'a1111111-1111-4111-8111-111111111111',
            'entity_type' => 'tree',
            'entity_id' => 'b2222222-2222-4222-8222-222222222222',
            'measurement_id' => 'c3333333-3333-4333-8333-333333333333',
            'submitted_at' => '2026-12-15T18:30:00Z',
            'client_version' => '1.0.0',
        ],
        userContext: [
            'user_id' => 'd4444444-4444-4444-8444-444444444444',
            'username' => 'alice',
            'role' => 'citizen',
            'trust_level' => 45,
            'account_created_at' => '2025-06-01T10:00:00Z',
            'account_updated_at' => '2026-12-10T12:00:00Z',
            'custom_data' => null,
        ],
        payload: [
            'species_id' => 'e5555555-5555-4555-8555-555555555555',
            'measurement' => ['height' => 18.5, 'inclination' => 4, 'trunk_diameter' => 42, 'note' => null],
            'photos' => [
                ['path' => 'trees/1.jpg', 'note' => null],
                ['path' => 'trees/2.jpg', 'note' => null],
            ],
            'step_length_measured' => true,
            'species_stats' => [
                'mean_height' => 18.5, 'std_height' => 0.0,
                'mean_inclination' => 4.0, 'std_inclination' => 0.0,
                'mean_trunk_diameter' => 42.0, 'std_trunk_diameter' => 0.0,
            ],
        ],
    );

    $result = app(WinnowClient::class)->submitMeasurement($envelope);

    expect($result->submissionId)->toBe('a1111111-1111-4111-8111-111111111111')
        ->and($result->status)->toBe(ValidationStatus::PendingReview)
        ->and($result->confidenceScore)->toBe(67.5)
        ->and($result->thresholds->autoApproveMin)->toBe(80)
        ->and($result->thresholds->manualReviewMin)->toBe(20)
        ->and($result->breakdown)->toHaveCount(1)
        ->and($result->breakdown[0]->rule)->toBe('height_factor')
        ->and($result->requiredValidations)->toHaveCount(1)
        ->and($result->requiredValidations[0]->reviewTier)->toBe('community_review')
        ->and($result->requiredValidations[0]->roleConfigs['expert']->weight)->toBe(2)
        ->and($result->votes)->toHaveCount(1)
        ->and($result->votes[0]->vote)->toBe('approve');

    Http::assertSent(function (Request $request) {
        return $request->method() === 'POST'
            && $request->url() === 'http://winnow-api:8000/api/v1/submissions'
            && $request->hasHeader('X-API-Key', 'wnw_test_secret_key')
            && $request->hasHeader('Accept', 'application/json')
            && $request['metadata']['submission_id'] === 'a1111111-1111-4111-8111-111111111111';
    });
});

test('getAvailableTasks sends query params and parses TaskList', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::response([
            'tasks' => [
                [
                    'submission_id' => 'a1111111-1111-4111-8111-111111111111',
                    'project_slug' => 'tree-app',
                    'entity_type' => 'tree',
                    'entity_id' => 'b2222222-2222-4222-8222-222222222222',
                    'measurement_id' => 'c3333333-3333-4333-8333-333333333333',
                    'confidence_score' => 54.2,
                    'review_tiers' => [
                        [
                            'threshold_score' => 2,
                            'role_configs' => ['expert' => ['weight' => 2, 'min_trust' => 0]],
                            'default_config' => null,
                            'blocked_roles' => ['guest'],
                            'review_tier' => 'expert_review',
                        ],
                    ],
                    'votes' => [],
                    'submitted_at' => '2026-12-15T18:30:00Z',
                ],
            ],
            'total' => 1,
            'page' => 2,
            'per_page' => 10,
        ], 200),
    ]);

    $taskList = app(WinnowClient::class)->getAvailableTasks(
        userTrust: 55,
        userRole: WinnowRole::Expert,
        userId: 'd4444444-4444-4444-8444-444444444444',
        entityType: 'tree',
        page: 2,
        perPage: 10,
    );

    expect($taskList->total)->toBe(1)
        ->and($taskList->page)->toBe(2)
        ->and($taskList->perPage)->toBe(10)
        ->and($taskList->tasks)->toHaveCount(1)
        ->and($taskList->tasks[0]->entityId)->toBe('b2222222-2222-4222-8222-222222222222')
        ->and($taskList->tasks[0]->reviewTiers[0]->reviewTier)->toBe('expert_review')
        ->and($taskList->tasks[0]->submittedAt)->toBe('2026-12-15T18:30:00Z');

    Http::assertSent(function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $request->method() === 'GET'
            && str_starts_with($request->url(), 'http://winnow-api:8000/api/v1/tasks/available')
            && $request->hasHeader('X-API-Key', 'wnw_test_secret_key')
            && $query === [
                'project_slug' => 'tree-app',
                'user_trust' => '55',
                'user_role' => 'expert',
                'page' => '2',
                'per_page' => '10',
                'user_id' => 'd4444444-4444-4444-8444-444444444444',
                'entity_type' => 'tree',
            ];
    });
});

test('castVote posts vote payload and parses VoteResult', function () {
    $submissionId = 'a1111111-1111-4111-8111-111111111111';

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/votes" => Http::response([
            'submission_id' => $submissionId,
            'vote_registered' => true,
            'current_votes' => ['approve' => 2, 'reject' => 0],
            'threshold_met' => true,
            'final_status' => 'approved',
            'message' => 'Vote recorded and threshold met.',
        ], 201),
    ]);

    $result = app(WinnowClient::class)->castVote(
        submissionId: $submissionId,
        userId: 'f6666666-6666-4666-8666-666666666666',
        vote: VoteDecision::Approve,
        userTrustLevel: 60,
        userRole: WinnowRole::Expert,
        note: 'Photos match stated height and DBH',
    );

    expect($result->submissionId)->toBe($submissionId)
        ->and($result->voteRegistered)->toBeTrue()
        ->and($result->currentVotes->approve)->toBe(2)
        ->and($result->currentVotes->reject)->toBe(0)
        ->and($result->thresholdMet)->toBeTrue()
        ->and($result->finalStatus)->toBe(ValidationStatus::Approved);

    Http::assertSent(function (Request $request) use ($submissionId) {
        return $request->method() === 'POST'
            && $request->url() === "http://winnow-api:8000/api/v1/submissions/{$submissionId}/votes"
            && $request->hasHeader('X-API-Key', 'wnw_test_secret_key')
            && $request->data() === [
                'user_id' => 'f6666666-6666-4666-8666-666666666666',
                'vote' => 'approve',
                'user_trust_level' => 60,
                'user_role' => 'expert',
                'note' => 'Photos match stated height and DBH',
            ];
    });
});

test('withdrawSubmission patches withdraw endpoint without request body', function () {
    $submissionId = 'a1111111-1111-4111-8111-111111111111';

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/withdraw" => Http::response(
            sampleScoringResultPayload(status: 'voided', supersedeReason: 'deleted'),
            200,
        ),
    ]);

    $result = app(WinnowClient::class)->withdrawSubmission($submissionId);

    expect($result->status)->toBe(ValidationStatus::Voided)
        ->and($result->supersedeReason)->toBe('deleted');

    Http::assertSent(function (Request $request) use ($submissionId) {
        return $request->method() === 'PATCH'
            && $request->url() === "http://winnow-api:8000/api/v1/submissions/{$submissionId}/withdraw"
            && $request->hasHeader('X-API-Key', 'wnw_test_secret_key')
            && $request->data() === [];
    });
});

test('overrideSubmission patches override endpoint with admin vote payload', function () {
    $submissionId = 'a1111111-1111-4111-8111-111111111111';

    Http::fake([
        "http://winnow-api:8000/api/v1/submissions/{$submissionId}/override" => Http::response(
            sampleScoringResultPayload(status: 'voided', supersedeReason: 'admin_overwrite'),
            200,
        ),
    ]);

    $result = app(WinnowClient::class)->overrideSubmission(
        submissionId: $submissionId,
        userId: 'd4444444-4444-4444-8444-444444444444',
        vote: OverrideDecision::Voided,
        userTrustLevel: 100,
        userRole: WinnowRole::Guest,
        note: 'Duplicate measurement',
    );

    expect($result->status)->toBe(ValidationStatus::Voided)
        ->and($result->supersedeReason)->toBe('admin_overwrite');

    Http::assertSent(function (Request $request) use ($submissionId) {
        return $request->method() === 'PATCH'
            && $request->url() === "http://winnow-api:8000/api/v1/submissions/{$submissionId}/override"
            && $request->hasHeader('X-API-Key', 'wnw_test_secret_key')
            && $request['vote'] === 'voided'
            && $request['note'] === 'Duplicate measurement';
    });
});

test('getResult fetches stored scoring result by submission ID', function () {
    $submissionId = 'a1111111-1111-4111-8111-111111111111';

    Http::fake([
        "http://winnow-api:8000/api/v1/results/{$submissionId}" => Http::response(
            sampleScoringResultPayload(status: 'approved'),
            200,
        ),
    ]);

    $result = app(WinnowClient::class)->getResult($submissionId);

    expect($result->submissionId)->toBe($submissionId)
        ->and($result->status)->toBe(ValidationStatus::Approved);

    Http::assertSent(function (Request $request) use ($submissionId) {
        return $request->method() === 'GET'
            && $request->url() === "http://winnow-api:8000/api/v1/results/{$submissionId}"
            && $request->hasHeader('X-API-Key', 'wnw_test_secret_key');
    });
});

test('maps 401 RFC 9457 ProblemDetail to WinnowAuthenticationException', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/results/*' => Http::response([
            'type' => 'https://winnow.example.com/errors/invalid-api-key',
            'title' => 'Invalid API Key',
            'status' => 401,
            'detail' => 'The supplied X-API-Key header is not recognized.',
            'instance' => '/api/v1/results/a1111111-1111-4111-8111-111111111111',
        ], 401, ['Content-Type' => 'application/problem+json']),
    ]);

    try {
        app(WinnowClient::class)->getResult('a1111111-1111-4111-8111-111111111111');
        $this->fail('Expected WinnowAuthenticationException was not thrown.');
    } catch (WinnowAuthenticationException $e) {
        expect($e->statusCode)->toBe(401)
            ->and($e->problemTypeSlug())->toBe('invalid-api-key')
            ->and($e->problem?->title)->toBe('Invalid API Key')
            ->and($e->getMessage())->toBe('The supplied X-API-Key header is not recognized.');
    }
});

test('maps 403 not-eligible ProblemDetail to WinnowNotEligibleException', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/submissions/*/votes' => Http::response([
            'type' => '/errors/not-eligible',
            'title' => 'Reviewer Not Eligible',
            'status' => 403,
            'detail' => 'Self-voting on your own submission is not allowed.',
        ], 403, ['Content-Type' => 'application/problem+json']),
    ]);

    try {
        app(WinnowClient::class)->castVote(
            'a1111111-1111-4111-8111-111111111111',
            'd4444444-4444-4444-8444-444444444444',
            VoteDecision::Approve,
            40,
            WinnowRole::Citizen,
        );
        $this->fail('Expected WinnowNotEligibleException was not thrown.');
    } catch (WinnowNotEligibleException $e) {
        expect($e)->toBeInstanceOf(WinnowAuthorizationException::class)
            ->and($e->statusCode)->toBe(403)
            ->and($e->problemTypeSlug())->toBe('not-eligible')
            ->and($e->getMessage())->toBe('Self-voting on your own submission is not allowed.');
    }
});

test('maps other 403 ProblemDetails to WinnowAuthorizationException rather than WinnowNotEligibleException', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/tasks/available*' => Http::response([
            'type' => 'https://winnow.example.com/errors/project-scope-mismatch',
            'title' => 'Project Scope Mismatch',
            'status' => 403,
            'detail' => 'API key does not belong to requested project.',
        ], 403, ['Content-Type' => 'application/problem+json']),
    ]);

    try {
        app(WinnowClient::class)->getAvailableTasks(userTrust: 50);
        $this->fail('Expected WinnowAuthorizationException was not thrown.');
    } catch (WinnowAuthorizationException $e) {
        expect($e)->not->toBeInstanceOf(WinnowNotEligibleException::class)
            ->and($e->problemTypeSlug())->toBe('project-scope-mismatch');
    }
});

test('maps 404 ProblemDetail to WinnowNotFoundException', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/results/*' => Http::response([
            'type' => '/errors/submission-not-found',
            'title' => 'Submission Not Found',
            'status' => 404,
            'detail' => 'No submission found for the given UUID.',
        ], 404, ['Content-Type' => 'application/problem+json']),
    ]);

    expect(fn () => app(WinnowClient::class)->getResult('00000000-0000-4000-8000-000000000000'))
        ->toThrow(WinnowNotFoundException::class, 'No submission found for the given UUID.');
});

test('maps 409 ProblemDetail to WinnowConflictException with conflict helpers', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/submissions/*/withdraw' => Http::response([
            'type' => 'https://winnow.example.com/errors/already-finalized',
            'title' => 'Submission Already Finalized',
            'status' => 409,
            'detail' => 'Cannot withdraw a submission that is already approved.',
        ], 409, ['Content-Type' => 'application/problem+json']),
        'http://winnow-api:8000/api/v1/submissions' => Http::response([
            'type' => 'https://winnow.example.com/errors/submission-conflict',
            'title' => 'Submission Conflict',
            'status' => 409,
            'detail' => 'Measurement is already finalized.',
        ], 409, ['Content-Type' => 'application/problem+json']),
    ]);

    try {
        app(WinnowClient::class)->withdrawSubmission('a1111111-1111-4111-8111-111111111111');
        $this->fail('Expected WinnowConflictException was not thrown.');
    } catch (WinnowConflictException $e) {
        expect($e->statusCode)->toBe(409)
            ->and($e->isAlreadyFinalized())->toBeTrue()
            ->and($e->isSubmissionConflict())->toBeFalse();
    }

    try {
        app(WinnowClient::class)->submitMeasurement(['metadata' => [], 'user_context' => [], 'payload' => []]);
        $this->fail('Expected WinnowConflictException was not thrown.');
    } catch (WinnowConflictException $e) {
        expect($e->statusCode)->toBe(409)
            ->and($e->isSubmissionConflict())->toBeTrue()
            ->and($e->isAlreadyFinalized())->toBeFalse();
    }
});

test('maps 422 ProblemDetail with field errors to WinnowValidationException', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/submissions' => Http::response([
            'type' => 'https://winnow.example.com/errors/validation-error',
            'title' => 'Payload Validation Failed',
            'status' => 422,
            'detail' => 'Stage 1 validation failed: 2 error(s) in payload.',
            'instance' => '/api/v1/submissions',
            'errors' => [
                [
                    'field' => 'measurement.height',
                    'message' => 'Input should be greater than 0',
                    'type' => 'greater_than',
                ],
                [
                    'field' => 'photos',
                    'message' => 'List should have at least 2 items after validation',
                    'type' => 'too_short',
                ],
            ],
        ], 422, ['Content-Type' => 'application/problem+json']),
    ]);

    try {
        app(WinnowClient::class)->submitMeasurement(['metadata' => [], 'user_context' => [], 'payload' => []]);
        $this->fail('Expected WinnowValidationException was not thrown.');
    } catch (WinnowValidationException $e) {
        expect($e->statusCode)->toBe(422)
            ->and($e->problemTypeSlug())->toBe('validation-error')
            ->and($e->fieldErrors())->toHaveCount(2)
            ->and($e->fieldErrors()[0]->field)->toBe('measurement.height')
            ->and($e->fieldErrors()[0]->message)->toBe('Input should be greater than 0')
            ->and($e->fieldErrors()[0]->type)->toBe('greater_than')
            ->and($e->errorsByField())->toBe([
                'measurement.height' => ['Input should be greater than 0'],
                'photos' => ['List should have at least 2 items after validation'],
            ]);
    }
});

test('maps 500 responses and connection timeouts to WinnowUnavailableException for graceful degradation', function () {
    Http::fake([
        'http://winnow-api:8000/api/v1/results/*' => Http::response([
            'type' => 'https://winnow.example.com/errors/internal',
            'title' => 'Internal Server Error',
            'status' => 500,
            'detail' => 'Unexpected database error.',
        ], 500, ['Content-Type' => 'application/problem+json']),
        'http://winnow-api:8000/health' => fn () => throw new ConnectionException('Connection timed out'),
    ]);

    try {
        app(WinnowClient::class)->getResult('a1111111-1111-4111-8111-111111111111');
        $this->fail('Expected WinnowUnavailableException was not thrown.');
    } catch (WinnowUnavailableException $e) {
        expect($e->statusCode)->toBe(500)
            ->and($e->problemTypeSlug())->toBe('internal')
            ->and($e->getMessage())->toBe('Unexpected database error.');
    }

    $client = app(WinnowClient::class);

    expect(fn () => $client->health())
        ->toThrow(WinnowUnavailableException::class, 'Unable to reach Winnow service: Connection timed out')
        ->and($client->isHealthy())->toBeFalse();
});
