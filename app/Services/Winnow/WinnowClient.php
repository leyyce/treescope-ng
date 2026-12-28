<?php

namespace App\Services\Winnow;

use App\Services\Winnow\DTOs\HealthStatus;
use App\Services\Winnow\DTOs\ProblemDetail;
use App\Services\Winnow\DTOs\ScoringResult;
use App\Services\Winnow\DTOs\SubmissionEnvelope;
use App\Services\Winnow\DTOs\TaskList;
use App\Services\Winnow\DTOs\VoteResult;
use App\Services\Winnow\Enums\OverrideDecision;
use App\Services\Winnow\Enums\VoteDecision;
use App\Services\Winnow\Enums\WinnowRole;
use App\Services\Winnow\Exceptions\WinnowAuthenticationException;
use App\Services\Winnow\Exceptions\WinnowAuthorizationException;
use App\Services\Winnow\Exceptions\WinnowConflictException;
use App\Services\Winnow\Exceptions\WinnowException;
use App\Services\Winnow\Exceptions\WinnowNotEligibleException;
use App\Services\Winnow\Exceptions\WinnowNotFoundException;
use App\Services\Winnow\Exceptions\WinnowUnavailableException;
use App\Services\Winnow\Exceptions\WinnowValidationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class WinnowClient
{
    public function __construct(
        private readonly ?string $baseUrl = null,
        private readonly ?string $apiKey = null,
        private readonly ?string $projectSlug = null,
        private readonly ?int $timeoutSeconds = null,
    ) {}

    /**
     * Unauthenticated liveness & readiness check (`GET /health`).
     *
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function health(): HealthStatus
    {
        $response = $this->send(fn (): Response => $this->unauthenticatedRequest()->get('/health'));

        return HealthStatus::fromArray($this->decodeJsonArray($response));
    }

    /**
     * Convenience health check returning false on any transport or readiness error.
     */
    public function isHealthy(): bool
    {
        try {
            return $this->health()->isReady();
        } catch (WinnowException) {
            return false;
        }
    }

    /**
     * Submit a measurement envelope for Stage 1 validation and scoring (`POST /api/v1/submissions`).
     *
     * @param  SubmissionEnvelope|array<string, mixed>  $envelope
     *
     * @throws WinnowValidationException
     * @throws WinnowConflictException
     * @throws WinnowAuthenticationException
     * @throws WinnowAuthorizationException
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function submitMeasurement(SubmissionEnvelope|array $envelope): ScoringResult
    {
        $body = $envelope instanceof SubmissionEnvelope ? $envelope->toArray() : $envelope;

        $response = $this->send(fn (): Response => $this->authenticatedRequest()->post('/api/v1/submissions', $body));

        return ScoringResult::fromArray($this->decodeJsonArray($response));
    }

    /**
     * Fetch review tasks available for the requesting reviewer (`GET /api/v1/tasks/available`).
     *
     * @param  list<string>|null  $measurementIds
     *
     * @throws WinnowAuthenticationException
     * @throws WinnowAuthorizationException
     * @throws WinnowValidationException
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function getAvailableTasks(
        int $userTrust,
        string|WinnowRole $userRole = WinnowRole::Citizen,
        ?string $userId = null,
        ?string $entityType = null,
        int $page = 1,
        int $perPage = 20,
        ?string $projectSlug = null,
        ?string $entityId = null,
        ?array $measurementIds = null,
        ?string $reviewTier = null,
    ): TaskList {
        $query = [
            'project_slug' => $this->projectSlug($projectSlug),
            'user_trust' => max(0, $userTrust),
            'user_role' => $userRole instanceof WinnowRole ? $userRole->value : $userRole,
            'page' => $page,
            'per_page' => $perPage,
        ];

        if ($userId !== null) {
            $query['user_id'] = $userId;
        }

        if ($entityType !== null) {
            $query['entity_type'] = $entityType;
        }

        if ($entityId !== null && $entityId !== '') {
            $query['entity_id'] = $entityId;
        }

        if ($reviewTier !== null && $reviewTier !== '') {
            $query['review_tier'] = $reviewTier;
        }

        // Serialize query parameters manually so repeated `measurement_id` values follow FastAPI's
        // `?measurement_id=u1&measurement_id=u2` convention rather than PHP's `measurement_id[0]=...`.
        $queryParts = [];
        foreach ($query as $key => $value) {
            $queryParts[] = rawurlencode($key).'='.rawurlencode((string) $value);
        }

        if ($measurementIds !== null && $measurementIds !== []) {
            foreach (array_values(array_unique($measurementIds)) as $measurementId) {
                $queryParts[] = 'measurement_id='.rawurlencode($measurementId);
            }
        }

        $uri = '/api/v1/tasks/available?'.implode('&', $queryParts);

        $response = $this->send(fn (): Response => $this->authenticatedRequest()->get($uri));

        return TaskList::fromArray($this->decodeJsonArray($response));
    }

    /**
     * Cast a reviewer vote on a pending submission (`POST /api/v1/submissions/{submission_id}/votes`).
     *
     * @throws WinnowNotEligibleException
     * @throws WinnowConflictException
     * @throws WinnowNotFoundException
     * @throws WinnowValidationException
     * @throws WinnowAuthenticationException
     * @throws WinnowAuthorizationException
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function castVote(
        string $submissionId,
        string $userId,
        VoteDecision $vote,
        int $userTrustLevel,
        string|WinnowRole $userRole,
        ?string $note = null,
    ): VoteResult {
        $body = [
            'user_id' => $userId,
            'vote' => $vote->value,
            'user_trust_level' => max(0, $userTrustLevel),
            'user_role' => $userRole instanceof WinnowRole ? $userRole->value : $userRole,
            'note' => $note,
        ];

        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()->post("/api/v1/submissions/{$submissionId}/votes", $body)
        );

        return VoteResult::fromArray($this->decodeJsonArray($response));
    }

    /**
     * Withdraw a pending submission (`PATCH /api/v1/submissions/{submission_id}/withdraw`).
     *
     * @throws WinnowConflictException
     * @throws WinnowNotFoundException
     * @throws WinnowAuthenticationException
     * @throws WinnowAuthorizationException
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function withdrawSubmission(string $submissionId): ScoringResult
    {
        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()->patch("/api/v1/submissions/{$submissionId}/withdraw")
        );

        return ScoringResult::fromArray($this->decodeJsonArray($response));
    }

    /**
     * Force a submission into a terminal state via admin override (`PATCH /api/v1/submissions/{submission_id}/override`).
     *
     * @throws WinnowNotFoundException
     * @throws WinnowValidationException
     * @throws WinnowAuthenticationException
     * @throws WinnowAuthorizationException
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function overrideSubmission(
        string $submissionId,
        string $userId,
        OverrideDecision $vote,
        int $userTrustLevel,
        string|WinnowRole $userRole,
        ?string $note = null,
    ): ScoringResult {
        $body = [
            'user_id' => $userId,
            'vote' => $vote->value,
            'user_trust_level' => max(0, $userTrustLevel),
            'user_role' => $userRole instanceof WinnowRole ? $userRole->value : $userRole,
            'note' => $note,
        ];

        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()->patch("/api/v1/submissions/{$submissionId}/override", $body)
        );

        return ScoringResult::fromArray($this->decodeJsonArray($response));
    }

    /**
     * Retrieve the stored scoring result for a submission (`GET /api/v1/results/{submission_id}`).
     *
     * @throws WinnowNotFoundException
     * @throws WinnowAuthenticationException
     * @throws WinnowAuthorizationException
     * @throws WinnowUnavailableException
     * @throws WinnowException
     */
    public function getResult(string $submissionId): ScoringResult
    {
        $response = $this->send(
            fn (): Response => $this->authenticatedRequest()->get("/api/v1/results/{$submissionId}")
        );

        return ScoringResult::fromArray($this->decodeJsonArray($response));
    }

    private function unauthenticatedRequest(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl())
            ->acceptJson()
            ->timeout($this->timeoutSeconds());
    }

    private function authenticatedRequest(): PendingRequest
    {
        return $this->unauthenticatedRequest()
            ->withHeaders([
                'X-API-Key' => $this->apiKey(),
            ]);
    }

    /**
     * @param  callable(): Response  $request
     */
    private function send(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $exception) {
            throw new WinnowUnavailableException(
                message: 'Unable to reach Winnow service: '.$exception->getMessage(),
                problem: null,
                statusCode: null,
                previous: $exception,
            );
        }

        if ($response->failed()) {
            throw $this->mapErrorResponse($response);
        }

        return $response;
    }

    private function mapErrorResponse(Response $response): WinnowException
    {
        $status = $response->status();
        $problem = ProblemDetail::fromResponse($response);

        if ($status >= 500) {
            return $problem !== null
                ? WinnowUnavailableException::fromProblem($problem)
                : new WinnowUnavailableException(
                    message: "Winnow service returned HTTP {$status}.",
                    problem: null,
                    statusCode: $status,
                );
        }

        if ($status === 401) {
            return $problem !== null
                ? WinnowAuthenticationException::fromProblem($problem)
                : new WinnowAuthenticationException(
                    message: "Winnow authentication failed (HTTP {$status}).",
                    problem: null,
                    statusCode: $status,
                );
        }

        if ($status === 403) {
            if ($problem?->typeSlug === 'not-eligible') {
                return WinnowNotEligibleException::fromProblem($problem);
            }

            return $problem !== null
                ? WinnowAuthorizationException::fromProblem($problem)
                : new WinnowAuthorizationException(
                    message: "Winnow request forbidden (HTTP {$status}).",
                    problem: null,
                    statusCode: $status,
                );
        }

        if ($status === 404) {
            return $problem !== null
                ? WinnowNotFoundException::fromProblem($problem)
                : new WinnowNotFoundException(
                    message: "Winnow resource not found (HTTP {$status}).",
                    problem: null,
                    statusCode: $status,
                );
        }

        if ($status === 409) {
            return $problem !== null
                ? WinnowConflictException::fromProblem($problem)
                : new WinnowConflictException(
                    message: "Winnow conflict (HTTP {$status}).",
                    problem: null,
                    statusCode: $status,
                );
        }

        if ($status === 422) {
            return $problem !== null
                ? WinnowValidationException::fromProblem($problem)
                : new WinnowValidationException(
                    message: "Winnow validation failed (HTTP {$status}).",
                    problem: null,
                    statusCode: $status,
                );
        }

        return $problem !== null
            ? WinnowException::fromProblem($problem)
            : new WinnowException(
                message: "Winnow request failed with HTTP {$status}.",
                problem: null,
                statusCode: $status,
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonArray(Response $response): array
    {
        $decoded = $response->json();

        if (! is_array($decoded)) {
            throw new WinnowUnavailableException(
                message: 'Winnow returned an unexpected non-JSON response.',
                problem: null,
                statusCode: $response->status(),
            );
        }

        return $decoded;
    }

    private function baseUrl(): string
    {
        return rtrim($this->baseUrl ?? (string) config('winnow.base_url', 'http://winnow-api:8000'), '/');
    }

    private function apiKey(): string
    {
        return $this->apiKey ?? (string) config('winnow.api_key', '');
    }

    private function projectSlug(?string $override = null): string
    {
        return $override ?? $this->projectSlug ?? (string) config('winnow.project_slug', 'tree-app');
    }

    private function timeoutSeconds(): int
    {
        return $this->timeoutSeconds ?? (int) config('winnow.timeout_seconds', 5);
    }
}
