<?php

namespace ApiMedia\FilamentQuickLogin\Tests\Fixtures;

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\Workbench\Organization;
use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;

final class NativeDefaultPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('native-default')
            ->path('native-default')
            ->login()
            ->authGuard('workbench')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class])
            ->tenant(Organization::class, slugAttribute: 'slug')
            ->pages([Dashboard::class])
            ->plugin(QuickLoginPlugin::make()->users(emails: ['ivan@example.test']));
    }
}
