<?php

namespace App\Services\Winnow\DTOs;

final readonly class ThresholdConfig
{
    public function __construct(
        public int $autoApproveMin,
        public int $manualReviewMin,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            autoApproveMin: (int) $data['auto_approve_min'],
            manualReviewMin: (int) $data['manual_review_min'],
        );
    }
}
