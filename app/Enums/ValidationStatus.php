<?php

namespace App\Enums;

enum ValidationStatus: string
{
    case Unsubmitted = 'unsubmitted';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Voided = 'voided';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Approved, self::Rejected, self::Voided => true,
            self::Unsubmitted, self::PendingReview => false,
        };
    }
}
