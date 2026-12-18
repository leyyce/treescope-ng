<?php

namespace App\Services\Winnow\Exceptions;

class WinnowConflictException extends WinnowException
{
    public function isAlreadyFinalized(): bool
    {
        return $this->problemTypeSlug() === 'already-finalized';
    }

    public function isSubmissionConflict(): bool
    {
        return $this->problemTypeSlug() === 'submission-conflict';
    }
}
