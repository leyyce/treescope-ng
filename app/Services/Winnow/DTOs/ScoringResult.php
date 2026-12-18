<?php

namespace App\Services\Winnow\DTOs;

use App\Enums\ValidationStatus;

final readonly class ScoringResult
{
    /**
     * @param  list<RuleBreakdown>  $breakdown
     * @param  list<RequiredValidation>  $requiredValidations
     * @param  list<ActiveVote>  $votes
     */
    public function __construct(
        public string $submissionId,
        public string $projectSlug,
        public string $entityType,
        public string $entityId,
        public string $measurementId,
        public string $ledgerEntryId,
        public string $createdAt,
        public ValidationStatus $status,
        public ?string $supersedes,
        public ?string $supersedeReason,
        public int $trustDelta,
        public float $confidenceScore,
        public array $breakdown,
        public array $requiredValidations,
        public ThresholdConfig $thresholds,
        public array $votes = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            submissionId: (string) $data['submission_id'],
            projectSlug: (string) $data['project_slug'],
            entityType: (string) $data['entity_type'],
            entityId: (string) $data['entity_id'],
            measurementId: (string) $data['measurement_id'],
            ledgerEntryId: (string) $data['ledger_entry_id'],
            createdAt: (string) $data['created_at'],
            status: ValidationStatus::from((string) $data['status']),
            supersedes: isset($data['supersedes']) ? (string) $data['supersedes'] : null,
            supersedeReason: isset($data['supersede_reason']) ? (string) $data['supersede_reason'] : null,
            trustDelta: (int) ($data['trust_delta'] ?? 0),
            confidenceScore: (float) $data['confidence_score'],
            breakdown: array_values(array_map(
                static fn (array $item): RuleBreakdown => RuleBreakdown::fromArray($item),
                array_filter($data['breakdown'] ?? [], 'is_array'),
            )),
            requiredValidations: array_values(array_map(
                static fn (array $item): RequiredValidation => RequiredValidation::fromArray($item),
                array_filter($data['required_validations'] ?? [], 'is_array'),
            )),
            thresholds: ThresholdConfig::fromArray($data['thresholds']),
            votes: array_values(array_map(
                static fn (array $item): ActiveVote => ActiveVote::fromArray($item),
                array_filter($data['votes'] ?? [], 'is_array'),
            )),
        );
    }
}
