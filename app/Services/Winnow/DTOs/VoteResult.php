<?php

namespace App\Services\Winnow\DTOs;

use App\Enums\ValidationStatus;

final readonly class VoteResult
{
    public function __construct(
        public string $submissionId,
        public bool $voteRegistered,
        public VoteTally $currentVotes,
        public bool $thresholdMet,
        public ?ValidationStatus $finalStatus,
        public string $message,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            submissionId: (string) $data['submission_id'],
            voteRegistered: (bool) $data['vote_registered'],
            currentVotes: VoteTally::fromArray($data['current_votes'] ?? []),
            thresholdMet: (bool) $data['threshold_met'],
            finalStatus: isset($data['final_status']) ? ValidationStatus::from((string) $data['final_status']) : null,
            message: (string) ($data['message'] ?? ''),
        );
    }
}
