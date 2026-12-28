<?php

namespace App\Services\Winnow\DTOs;

final readonly class TaskList
{
    /**
     * @param  list<TaskItem>  $tasks
     * @param  list<string>  $availableTiers
     */
    public function __construct(
        public array $tasks,
        public int $total,
        public int $page,
        public int $perPage,
        public array $availableTiers = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            tasks: array_values(array_map(
                static fn (array $item): TaskItem => TaskItem::fromArray($item),
                array_filter($data['tasks'] ?? [], 'is_array'),
            )),
            total: (int) ($data['total'] ?? 0),
            page: (int) ($data['page'] ?? 1),
            perPage: (int) ($data['per_page'] ?? 20),
            availableTiers: array_values(array_map(
                static fn (mixed $tier): string => (string) $tier,
                array_filter($data['available_tiers'] ?? [], static fn (mixed $tier): bool => is_string($tier) && $tier !== ''),
            )),
        );
    }
}
