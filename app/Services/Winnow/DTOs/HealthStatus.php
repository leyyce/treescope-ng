<?php

namespace App\Services\Winnow\DTOs;

final readonly class HealthStatus
{
    public function __construct(
        public string $status,
        public bool $registryLoaded,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            status: (string) ($data['status'] ?? ''),
            registryLoaded: (bool) ($data['registry_loaded'] ?? false),
        );
    }

    public function isReady(): bool
    {
        return $this->status === 'ok' && $this->registryLoaded;
    }
}
