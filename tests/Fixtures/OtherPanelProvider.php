<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\Workbench\DemoUsersSeeder;
use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;

final class OtherPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('other')
            ->path('other')
            ->login()
            ->authGuard('workbench')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class])
            ->pages([Dashboard::class])
            ->plugin(QuickLoginPlugin::make()->users(array_keys(DemoUsersSeeder::ACCOUNTS)));
    }
}
