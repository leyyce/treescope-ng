<?php

namespace App\Services\Winnow\DTOs;

use Illuminate\Http\Client\Response;

final readonly class ProblemDetail
{
    /**
     * @param  list<FieldError>  $errors
     */
    public function __construct(
        public string $type,
        public string $typeSlug,
        public string $title,
        public int $status,
        public string $detail,
        public ?string $instance = null,
        public array $errors = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, ?int $fallbackStatus = null): self
    {
        $type = (string) ($data['type'] ?? 'about:blank');
        $rawErrors = is_array($data['errors'] ?? null) ? $data['errors'] : [];

        $errors = array_values(array_map(
            static fn (array $error): FieldError => FieldError::fromArray($error),
            array_filter($rawErrors, 'is_array'),
        ));

        return new self(
            type: $type,
            typeSlug: self::extractSlug($type),
            title: (string) ($data['title'] ?? 'Winnow Error'),
            status: (int) ($data['status'] ?? $fallbackStatus ?? 500),
            detail: (string) ($data['detail'] ?? ''),
            instance: isset($data['instance']) ? (string) $data['instance'] : null,
            errors: $errors,
        );
    }

    public static function fromResponse(Response $response): ?self
    {
        $decoded = $response->json();

        if (! is_array($decoded)) {
            return null;
        }

        if (! isset($decoded['type']) && ! isset($decoded['title']) && ! isset($decoded['detail'])) {
            return null;
        }

        return self::fromArray($decoded, $response->status());
    }

    public static function extractSlug(string $type): string
    {
        $path = parse_url($type, PHP_URL_PATH);
        $normalized = trim(is_string($path) && $path !== '' ? $path : $type, '/');

        if ($normalized === '') {
            return '';
        }

        $segments = explode('/', $normalized);

        return end($segments) ?: '';
    }
}
