<?php

namespace App\Services\Winnow\DTOs;

final readonly class VoteTally
{
    public function __construct(
        public int $approve,
        public int $reject,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            approve: (int) ($data['approve'] ?? 0),
            reject: (int) ($data['reject'] ?? 0),
        );
    }
}
