<?php

namespace App\Services\Winnow\DTOs;

final readonly class WebhookProcessingResult
{
    public function __construct(
        public bool $duplicate,
        public bool $measurementFound,
        public bool $measurementUpdated,
        public bool $userFound,
        public ?int $newTrustLevel = null,
        public ?string $statusSkipReason = null,
    ) {}

    public static function duplicate(): self
    {
        return new self(
            duplicate: true,
            measurementFound: false,
            measurementUpdated: false,
            userFound: false,
            newTrustLevel: null,
            statusSkipReason: 'duplicate',
        );
    }
}
