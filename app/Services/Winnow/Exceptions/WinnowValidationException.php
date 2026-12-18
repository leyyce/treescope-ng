<?php

namespace App\Services\Winnow\Exceptions;

class WinnowValidationException extends WinnowException
{
    /**
     * Group per-field RFC 9457 validation errors by field name.
     *
     * @return array<string, list<string>>
     */
    public function errorsByField(): array
    {
        $grouped = [];

        foreach ($this->fieldErrors() as $error) {
            $grouped[$error->field][] = $error->message;
        }

        return $grouped;
    }
}
