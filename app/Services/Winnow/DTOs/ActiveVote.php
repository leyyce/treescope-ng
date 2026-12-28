<?php

namespace App\Services\Winnow\DTOs;

final readonly class ActiveVote
{
    public function __construct(
        public string $userId,
        public string $userRole,
        public string $vote,
        public bool $isOverride,
        public ?string $note,
        public string $createdAt,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            userId: (string) $data['user_id'],
            userRole: (string) $data['user_role'],
            vote: (string) $data['vote'],
            isOverride: (bool) $data['is_override'],
            note: isset($data['note']) ? (string) $data['note'] : null,
            createdAt: (string) $data['created_at'],
        );
    }
}
