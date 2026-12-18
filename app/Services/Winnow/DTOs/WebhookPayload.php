<?php

namespace App\Services\Winnow\DTOs;

use App\Enums\ValidationStatus;
use Carbon\CarbonImmutable;

final readonly class WebhookPayload
{
    public function __construct(
        public string $eventId,
        public string $eventType,
        public CarbonImmutable $occurredAt,
        public string $projectSlug,
        public string $submissionId,
        public string $entityType,
        public string $entityId,
        public string $measurementId,
        public string $userId,
        public ValidationStatus $newStatus,
        public ?string $supersedes,
        public ?string $supersedeReason,
        public int $trustDelta,
        public float $confidenceScore,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            eventId: (string) $data['event_id'],
            eventType: (string) $data['event_type'],
            occurredAt: CarbonImmutable::parse((string) $data['occurred_at']),
            projectSlug: (string) $data['project_slug'],
            submissionId: (string) $data['submission_id'],
            entityType: (string) $data['entity_type'],
            entityId: (string) $data['entity_id'],
            measurementId: (string) $data['measurement_id'],
            userId: (string) $data['user_id'],
            newStatus: ValidationStatus::from((string) $data['new_status']),
            supersedes: isset($data['supersedes']) ? (string) $data['supersedes'] : null,
            supersedeReason: isset($data['supersede_reason']) ? (string) $data['supersede_reason'] : null,
            trustDelta: (int) $data['trust_delta'],
            confidenceScore: (float) $data['confidence_score'],
        );
    }
}
