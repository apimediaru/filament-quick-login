#!/usr/bin/env bash
set -euo pipefail

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir "$tmp/dist"
git archive HEAD | tar -xf - -C "$tmp/dist"
package=$(composer show --self --name-only)

composer create-project --no-install --no-scripts --no-interaction laravel/laravel "$tmp/app" '^13.0'
cd "$tmp/app"
composer config repositories.release path "$tmp/dist"
composer require 'filament/filament:^5.0' --no-update
composer require --dev "$package:@dev" --no-update
COMPOSER_MIRROR_PATH_REPOS=1 composer update --prefer-dist --no-interaction --no-progress

cat > app/Providers/SmokePanelProvider.php <<'PHP'
<?php

namespace App\Providers;

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;

final class SmokePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel->default()->id('smoke')->path('smoke')->login()
            ->middleware(['web'])->authMiddleware([Authenticate::class])->pages([Dashboard::class]);

        if ($this->app->environment('local') && class_exists(QuickLoginPlugin::class)) {
            $panel->plugin(QuickLoginPlugin::make()->users(['missing@example.test']));
        }

        return $panel;
    }
}
PHP

cat > bootstrap/providers.php <<'PHP'
<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\SmokePanelProvider::class,
];
PHP

cat > "$tmp/check.php" <<'PHP'
<?php

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\QuickLoginServiceProvider;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$installed = $argv[1] === 'installed';
if (class_exists(QuickLoginPlugin::class) !== $installed || (bool) $app->getProvider(QuickLoginServiceProvider::class) !== $installed) {
    throw new RuntimeException('Unexpected package installation or discovery state.');
}

if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}

$response = $app->make(Kernel::class)->handle(Request::create('/smoke/login'));
if ($response->getStatusCode() !== 200 || ! str_contains($response->getContent(), 'Sign in')) {
    throw new RuntimeException('The Filament login page failed to load.', $response->getStatusCode());
}
$enabled = $installed && $app->environment('local');
if (str_contains($response->getContent(), 'Run the application seeder to create this account.') !== $enabled
    || $app['router']->has('filament.smoke.quick-login') !== $enabled) {
    throw new RuntimeException('Unexpected quick login component state.');
}
PHP

export APP_ENV=local CACHE_STORE=array DB_CONNECTION=sqlite DB_DATABASE=:memory: SESSION_DRIVER=array
APP_KEY=$(php -r 'echo "base64:", base64_encode(random_bytes(32));')
export APP_KEY
php "$tmp/check.php" installed
APP_ENV=production php "$tmp/check.php" installed
composer install --no-dev --prefer-dist --no-interaction --no-progress
php "$tmp/check.php" omitted
APP_ENV=production php "$tmp/check.php" omitted
