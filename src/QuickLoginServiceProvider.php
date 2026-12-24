<?php

namespace ApiMedia\FilamentQuickLogin;

use Spatie\LaravelPackageTools as PackageTools;

final class QuickLoginServiceProvider extends PackageTools\PackageServiceProvider
{
    public const NAME = 'filament-quick-login';

    public function configurePackage(PackageTools\Package $package): void
    {
        $package
            ->name(self::NAME)
            ->hasTranslations()
            ->hasViews();
    }
}
