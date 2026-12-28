<?php

namespace App\Services\Winnow\DTOs;

final readonly class SubmissionEnvelope
{
    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $userContext
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public array $metadata,
        public array $userContext,
        public array $payload,
    ) {}

    /**
     * @return array{
     *     metadata: array<string, mixed>,
     *     user_context: array<string, mixed>,
     *     payload: array<string, mixed>
     * }
     */
    public function toArray(): array
    {
        return [
            'metadata' => $this->metadata,
            'user_context' => $this->userContext,
            'payload' => $this->payload,
        ];
    }
}
