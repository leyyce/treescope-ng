<?php

namespace App\Services\Winnow\DTOs;

final readonly class RuleBreakdown
{
    public function __construct(
        public string $rule,
        public float $weight,
        public float $score,
        public float $weightedScore,
        public ?string $details = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            rule: (string) $data['rule'],
            weight: (float) $data['weight'],
            score: (float) $data['score'],
            weightedScore: (float) $data['weighted_score'],
            details: isset($data['details']) ? (string) $data['details'] : null,
        );
    }
}
