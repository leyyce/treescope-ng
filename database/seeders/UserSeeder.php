<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $demoAccounts = [
            [
                'username' => 'TreeScope',
                'first_name' => 'Tree',
                'last_name' => 'Scope',
                'email' => 'admin@treescope.de',
                'password' => 'a.b.123456',
                'step_length' => 80,
                'trust_level' => 100,
                'roles' => ['Super Admin'],
            ],
            [
                'username' => 'ExpertUser',
                'first_name' => 'Elena',
                'last_name' => 'Forster',
                'email' => 'expert@treescope.de',
                'password' => 'password',
                'step_length' => 78,
                'trust_level' => 85,
                'roles' => ['Expert'],
            ],
            [
                'username' => 'TrustedCitizen',
                'first_name' => 'Jonas',
                'last_name' => 'Weber',
                'email' => 'trusted.citizen@treescope.de',
                'password' => 'password',
                'step_length' => 75,
                'trust_level' => 55,
                'roles' => ['User'],
            ],
            [
                'username' => 'NewCitizen',
                'first_name' => 'Maya',
                'last_name' => 'Klein',
                'email' => 'new.citizen@treescope.de',
                'password' => 'password',
                'step_length' => 70,
                'trust_level' => 10,
                'roles' => ['User'],
            ],
        ];

        foreach ($demoAccounts as $account) {
            $user = User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'username' => $account['username'],
                    'first_name' => $account['first_name'],
                    'last_name' => $account['last_name'],
                    'password' => Hash::make($account['password']),
                    'step_length' => $account['step_length'],
                ],
            );

            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
                'trust_level' => $account['trust_level'],
            ]);
            $user->syncTrustLevelFromScore();
            $user->save();

            $user->syncRoles($account['roles']);
        }

        // Additional varied community accounts with synced trust tiers
        $extraTrustScores = [5, 18, 35, 62, 80];
        foreach ($extraTrustScores as $trustScore) {
            $user = User::factory()->create();
            $user->forceFill(['trust_level' => $trustScore]);
            $user->syncTrustLevelFromScore();
            $user->save();
            $user->syncRoles(['User']);
        }

        User::factory(2)->unverified()->create()->each(function (User $user): void {
            $user->forceFill(['trust_level' => 0]);
            $user->syncTrustLevelFromScore();
            $user->save();
            $user->syncRoles(['User']);
        });
    }
}
