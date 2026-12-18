<?php

namespace App\Services\Winnow\DTOs;

final readonly class TaskList
{
    /**
     * @param  list<TaskItem>  $tasks
     */
    public function __construct(
        public array $tasks,
        public int $total,
        public int $page,
        public int $perPage,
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
        );
    }
}
