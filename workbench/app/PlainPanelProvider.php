<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

final class PlainPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('plain')
            ->path('plain')
            ->brandName('Quick Login · Single account')
            ->login()
            ->authGuard('workbench')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class])
            ->pages([FilteredDashboard::class])
            ->plugin(QuickLoginPlugin::make()->users(['zoe@example.test', 'missing@example.test']));
    }
}
