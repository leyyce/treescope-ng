<?php

namespace App\Services\Winnow\Enums;

enum OverrideDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
    case Voided = 'voided';
}
