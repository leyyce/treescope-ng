<?php

namespace App\Services\Winnow\Enums;

enum VoteDecision: string
{
    case Approve = 'approve';
    case Reject = 'reject';
}
