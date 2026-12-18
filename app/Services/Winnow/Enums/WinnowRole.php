<?php

namespace App\Services\Winnow\Enums;

enum WinnowRole: string
{
    case Expert = 'expert';
    case Citizen = 'citizen';
    case Guest = 'guest';
}
