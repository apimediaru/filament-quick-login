<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

final class DemoUsersSeeder extends Seeder
{
    public const ACCOUNTS = [
        'alex@example.test' => 'Alex Rivera',
        'anna@example.test' => 'Anna Chen',
        'dan@example.test' => 'Dan Kim',
        'eva@example.test' => 'Eva Santos',
        'hugo@example.test' => 'Hugo Martins',
        'leah@example.test' => 'Leah Patel',
        'maya@example.test' => 'Maya Reed',
        'noah@example.test' => 'Noah Wilson',
        'zoe@example.test' => 'Zoe Novak',
    ];

    public function run(): void
    {
        foreach (self::ACCOUNTS as $email => $name) {
            $user = User::query()->firstOrCreate(['email' => $email], [
                'name' => $name,
                'password' => Hash::make('password'),
            ]);

            if (! $user->organizations()->exists()) {
                $organization = Organization::query()->firstOrCreate(['name' => match ($email) {
                    'alex@example.test', 'anna@example.test', 'dan@example.test' => 'Northwind',
                    'eva@example.test', 'hugo@example.test', 'leah@example.test' => 'Contoso',
                    default => 'Fabrikam',
                }]);
                $user->organizations()->attach($organization);
            }

            if ($user->demo_roles === null) {
                $user->update(['demo_roles' => match ($email) {
                    'alex@example.test' => ['Administrator', 'Reviewer'],
                    'anna@example.test' => ['Administrator'],
                    'noah@example.test' => ['Reviewer'],
                    'zoe@example.test' => [],
                    default => ['Operator'],
                }]);
            }
        }
    }
}
