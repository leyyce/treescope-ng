<?php

namespace App\Services\Winnow\DTOs;

final readonly class RoleConfig
{
    public function __construct(
        public int $weight,
        public int $minTrust,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            weight: (int) $data['weight'],
            minTrust: (int) $data['min_trust'],
        );
    }
}
