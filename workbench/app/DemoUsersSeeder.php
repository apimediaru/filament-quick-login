<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class DemoUsersSeeder extends Seeder
{
    public const LONG_USERNAME = 'elena-with-a-long-sign-in-identifier-for-workbench';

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

            if ($user->getAttribute('username') === null) {
                $user->update(['username' => Str::before($email, '@')]);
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

        $alex = User::query()->where('username', 'alex')->sole();
        $northwind = $alex->currentOrganization();
        $northwind?->update(['slug' => 'northwind']);
        if ($northwind !== null) {
            $alex->organizations()->updateExistingPivot($northwind->getKey(), [
                'roles' => json_encode(['Lead administrator for customer service, onboarding, and cross-department operations in the organization'], JSON_THROW_ON_ERROR),
            ]);
        }
        $ivan = User::query()->firstOrCreate(['email' => 'ivan@example.test'], [
            'name' => 'Ivan Petrov',
            'username' => 'ivan',
            'phone' => '+0079991234567',
            'password' => Hash::make('password'),
        ]);

        foreach (['denied' => false, 'no-company' => true] as $username => $access) {
            User::query()->firstOrCreate(['email' => $username.'@example.test'], [
                'name' => '',
                'username' => $username,
                'password' => Hash::make('password'),
                'can_access_panel' => $access,
            ]);
        }

        foreach ([
            'north-hub' => ['Manager', 'Reviewer', 'Coordinator', 'Analyst', 'Dispatcher', 'Supervisor', 'Operator', 'Auditor', 'Editor', 'Observer'],
            'south-hub' => ['Dealer', 'An exceptionally long role label used to check wrapping on small screens'],
        ] as $slug => $roles) {
            $organization = Organization::query()->firstOrCreate(['slug' => $slug], ['name' => 'Meridian']);
            $ivan->organizations()->syncWithoutDetaching([$organization->getKey() => ['roles' => json_encode($roles, JSON_THROW_ON_ERROR)]]);
        }

        $south = Organization::query()->where('slug', 'south-hub')->sole();
        foreach ([self::LONG_USERNAME, 'elena-alias'] as $username) {
            $elena = User::query()->firstOrCreate(['email' => $username.'@example.test'], [
                'name' => 'Elena Alexandra Konstantinova de la Rivera',
                'username' => $username,
                'password' => Hash::make('password'),
            ]);
            $elena->organizations()->syncWithoutDetaching([$south->getKey() => [
                'roles' => json_encode(['An exceptionally long primary role for the organization', 'Reviewer'], JSON_THROW_ON_ERROR),
            ]]);
        }
    }
}
