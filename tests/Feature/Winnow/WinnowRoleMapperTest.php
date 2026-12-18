<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Winnow\Enums\WinnowRole;
use App\Services\Winnow\WinnowRoleMapper;

test('maps Spatie roles to Winnow tree-app roles with strict priority', function (array $roles, WinnowRole $expected) {
    foreach ($roles as $roleName) {
        Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();
    $user->syncRoles($roles);

    $mapper = app(WinnowRoleMapper::class);

    expect($mapper->map($user))->toBe($expected)
        ->and($mapper->mapToString($user))->toBe($expected->value);
})->with([
    'Expert only' => [['Expert'], WinnowRole::Expert],
    'User only' => [['User'], WinnowRole::Citizen],
    'User + Expert prioritizes Expert' => [['User', 'Expert'], WinnowRole::Expert],
    'Admin + Expert prioritizes Expert' => [['Admin', 'Expert'], WinnowRole::Expert],
    'Admin + User maps to citizen' => [['Admin', 'User'], WinnowRole::Citizen],
    'Admin only maps to guest' => [['Admin'], WinnowRole::Guest],
    'Super Admin only maps to guest' => [['Super Admin'], WinnowRole::Guest],
    'Guest only maps to guest' => [['Guest'], WinnowRole::Guest],
    'Dynamic custom role maps to guest' => [['Field Coordinator'], WinnowRole::Guest],
    'No roles maps to guest' => [[], WinnowRole::Guest],
]);
