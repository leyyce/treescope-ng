<?php

namespace App\Services\Winnow\DTOs;

final readonly class FieldError
{
    public function __construct(
        public string $field,
        public string $message,
        public string $type,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            field: (string) ($data['field'] ?? ''),
            message: (string) ($data['message'] ?? ''),
            type: (string) ($data['type'] ?? ''),
        );
    }

    /**
     * @return array{field: string, message: string, type: string}
     */
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'message' => $this->message,
            'type' => $this->type,
        ];
    }
}
