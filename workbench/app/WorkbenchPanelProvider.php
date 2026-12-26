<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Filament\PanelProvider;

final class WorkbenchPanelProvider extends PanelProvider
{
    public function register(): void
    {
        config([
            'auth.guards.workbench' => ['driver' => 'session', 'provider' => 'workbench'],
            'auth.providers.workbench' => ['driver' => 'eloquent', 'model' => User::class],
        ]);

        parent::register();
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('workbench')
            ->path('')
            ->brandName('Filament Quick Login · Workbench')
            ->login()
            ->spa()
            ->authGuard('workbench')
            ->middleware(['web'])
            ->authMiddleware([Authenticate::class])
            ->pages([FilteredDashboard::class, AlexOnlyDashboard::class])
            ->resources([OrganizationResource::class])
            ->userMenuItems([Action::make('plain')->label('Single-account panel')->url('/plain')])
            ->plugin(QuickLoginPlugin::make()
                ->users(array_keys(DemoUsersSeeder::ACCOUNTS))
                ->roles(fn (User $user): array => $user->demo_roles ?? [])
                ->tenant(fn (User $user): ?Organization => $user->currentOrganization()));
    }
}
