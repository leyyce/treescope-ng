<?php

namespace App\Services\Winnow;

use App\Models\User;
use App\Services\Winnow\Enums\WinnowRole;

class WinnowRoleMapper
{
    /**
     * Map Spatie roles on a TreeScope User to the Winnow `tree-app` role vocabulary.
     *
     * Strict priority order (to prevent unknown custom roles from falling back to Winnow's default_config):
     * 1. User has Spatie role 'Expert' => 'expert'
     * 2. Else user has Spatie role 'User' => 'citizen'
     * 3. Else (including pure Admin / Super Admin / Guest / any custom role) => 'guest' (blocked in Winnow)
     */
    public function map(User $user): WinnowRole
    {
        if ($user->hasRole('Expert')) {
            return WinnowRole::Expert;
        }

        if ($user->hasRole('User')) {
            return WinnowRole::Citizen;
        }

        return WinnowRole::Guest;
    }

    public function mapToString(User $user): string
    {
        return $this->map($user)->value;
    }
}
