<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

final class NativePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('native')
            ->path('native')
            ->brandName('Quick Login · Native tenancy')
            ->login(UsernameLogin::class)
            ->spa()
            ->authGuard('workbench')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class])
            ->tenant(Organization::class, slugAttribute: 'slug')
            ->pages([FilteredDashboard::class, AlexOnlyDashboard::class])
            ->plugin(QuickLoginPlugin::make()
                ->users(['ivan', 'alex', 'anna', 'denied', 'no-company', DemoUsersSeeder::LONG_USERNAME, 'elena-alias'], column: 'username')
                ->tenants()
                ->roles(fn (User $user, Organization $company): array => $user->labelsFor($company)));
    }
}
