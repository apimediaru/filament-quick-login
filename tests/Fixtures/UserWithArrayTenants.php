<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use ApiMedia\FilamentQuickLogin\Workbench\User;
use Filament\Panel;

final class UserWithArrayTenants extends User
{
    public function getTenants(Panel $panel): array
    {
        $tenants = parent::getTenants($panel)->all();

        return [...$tenants, ...$tenants];
    }
}
