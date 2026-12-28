<?php

namespace App\Services\Winnow\DTOs;

final readonly class TaskItem
{
    /**
     * @param  list<RequiredValidation>  $reviewTiers
     * @param  list<ActiveVote>  $votes
     */
    public function __construct(
        public string $submissionId,
        public string $projectSlug,
        public string $entityType,
        public string $entityId,
        public string $measurementId,
        public float $confidenceScore,
        public array $reviewTiers,
        public array $votes,
        public string $submittedAt,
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
            confidenceScore: (float) $data['confidence_score'],
            reviewTiers: array_values(array_map(
                static fn (array $item): RequiredValidation => RequiredValidation::fromArray($item),
                array_filter($data['review_tiers'] ?? [], 'is_array'),
            )),
            votes: array_values(array_map(
                static fn (array $item): ActiveVote => ActiveVote::fromArray($item),
                array_filter($data['votes'] ?? [], 'is_array'),
            )),
            submittedAt: (string) $data['submitted_at'],
        );
    }
}
