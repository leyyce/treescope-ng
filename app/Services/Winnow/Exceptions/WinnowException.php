<?php

namespace App\Services\Winnow\Exceptions;

use App\Services\Winnow\DTOs\FieldError;
use App\Services\Winnow\DTOs\ProblemDetail;
use RuntimeException;
use Throwable;

class WinnowException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?ProblemDetail $problem = null,
        public readonly ?int $statusCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode ?? 0, $previous);
    }

    public static function fromProblem(ProblemDetail $problem, ?Throwable $previous = null): static
    {
        $message = $problem->detail !== ''
            ? $problem->detail
            : $problem->title;

        return new static(
            message: $message,
            problem: $problem,
            statusCode: $problem->status,
            previous: $previous,
        );
    }

    public function problemTypeSlug(): ?string
    {
        return $this->problem?->typeSlug;
    }

    /**
     * @return list<FieldError>
     */
    public function fieldErrors(): array
    {
        return $this->problem?->errors ?? [];
    }
}
