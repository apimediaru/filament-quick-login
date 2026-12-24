<?php

namespace ApiMedia\FilamentQuickLogin\Workbench;

use Filament\Facades\Filament;

final class AlexOnlyDashboard extends FilteredDashboard
{
    protected static string $routePath = '/alex-only';

    protected static ?string $title = 'Alex-only dashboard';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->getAttribute('email') === 'alex@example.test';
    }
}
