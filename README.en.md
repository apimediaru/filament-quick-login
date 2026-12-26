# Filament Quick Login

[Русский](README.md) · **English**

Sign in as a test user in one click and switch accounts from the Filament top bar. Check the same page with different roles or as employees of different organizations.

> [!WARNING]
> **Use only in isolated local development. Keep Quick Login disabled in production and on shared environments.**
> Anyone who can reach the login page while the plugin is active can see the account list and sign in **without a password**, including as an administrator if one is listed.
>
> - Install as a development dependency. In production, set `APP_ENV=production`, run `composer install --no-dev` and build the configuration and route caches in the target environment.
> - Register the plugin only in `local` as shown below. Never expose the local panel through a public tunnel. Use a separate test database and fictional accounts.
> - After deployment, check that the login page has no account list and that `php artisan route:list --path=quick-login` shows no plugin route.

## Screenshots

| Standard panel | Multiple organizations (multi-tenant) |
| --- | --- |
| ![Password login and a flat list of test accounts](docs/screenshots/simple.png) | ![Accounts grouped by Northwind and Contoso on the login page](docs/screenshots/grouped.png) |
| ![Top bar switcher with the current account marked](docs/screenshots/simple-menu.png) | ![Selecting someone from another organization in the top bar](docs/screenshots/grouped-menu.png) |

On desktop, the account list appears beside the password form. On mobile, open the **Quick login** tab. From an empty username, phone or email field, press **↓** to select the first available account or **↑** for the last. Use the arrow keys to move, **Enter** to sign in and **Esc** to dismiss the role list and then close the top bar switcher and return focus to its button. On desktop, keyboard hints appear below the list.

When you sign in with a password, Filament handles the second factor. The account list and tabs disappear during the [verification step](docs/screenshots/mfa.png). **Quick login and account switching do not ask for a password or a second factor.** Use password login to test multi-factor authentication.

The separate **Switch account** button is registered through `TOPBAR_END`. The avatar opens Filament's native user menu, including any panel links added by the application. On desktop the button shows the name or identifier and the role. When there are no roles, a distinct identifier appears under the name. On mobile the button uses an icon and the open switcher shows the full account details.

In `tenants()` mode, accounts are grouped by organization and roles belong to the selected pair. A highlight and check mark identify the current pair. You can still open its role list and select another organization for the same user. Unavailable entries show a reason. The switcher keeps the current account visible when there are no available alternatives.

Switching accounts clears the password confirmation. In regular mode it reloads the current URL, including filters in the query string. In `tenants()` mode it opens the selected organization's start URL. Unsaved form data is lost. If the new user cannot access the page, the application may return 403 or 404.

## Installation

Requires PHP 8.3+, Laravel 13 and Filament 5. Install the package from your application directory. [Package on Packagist](https://packagist.org/packages/apimediaru/filament-quick-login)

```bash
composer require --dev 'apimediaru/filament-quick-login:^0.3.0'
```

> [!NOTE]
> On a fresh install, Composer may block OpenSpout 4, a dependency of Filament 5.12.7. [Advisory GHSA-84qc-g7hh-cwgg](https://github.com/openspout/openspout/security/advisories/GHSA-84qc-g7hh-cwgg) affects ODS and XLSX readers. Quick Login does not read spreadsheets. Check your application's dependencies and available Filament updates. The exception in this package's CI does not apply to your application.

## Standard panel setup

Keep your normal login form. Register the plugin inside the panel provider's `panel()` method. The `class_exists()` check allows the panel to load without development dependencies.

```php
use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;

// Keep your normal login form and panel middleware.
$panel->login();

if ($this->app->environment('local') && class_exists(QuickLoginPlugin::class)) {
    $panel->plugin(
        QuickLoginPlugin::make()->users(['alex@example.test', 'anna@example.test']),
    );
}

return $panel;
```

After registering the plugin in your local panel, publish the styles. Repeat this step after package updates unless your application runs `filament:upgrade` automatically.

```bash
php artisan filament:assets
```

Filament loads the stylesheet on the login page and in the top bar. The component uses the panel’s `gray` and `primary` palettes in light and dark mode. No custom theme or Vite build is required.

If your project tracks published styles in Git, add `/public/css/apimediaru/filament-quick-login/` to the application’s `.gitignore`. This stylesheet is only needed locally.

Use a session guard with an Eloquent provider and one column on the user model (`email` by default). Your application creates users, assigns roles and manages memberships. The plugin requires no published configuration or migrations.

| Method | Argument | When to use it |
| --- | --- | --- |
| `users()` | A list of strings or a callback returning the list, with an optional `column` | Always. An empty list hides the component |
| `roles()` | A user callback, a user-and-organization callback in `tenants()` mode, or an enum class | Optional role labels |
| `tenant()` | A callback receiving the user and returning an organization or `null` | Group accounts by one organization each |
| `tenants()` | No arguments | Choose a user and organization pair on a native Filament tenant panel |

To share a list with your seeder, use `->users(fn (): array => config('dev.quick_login_emails', []))` and return an array of addresses from that setting. If a record is missing, the Unavailable section lists “Account not found” as the reason. The section opens automatically when there are no available options. Duplicate database matches and a failed `FilamentUser::canAccessPanel()` check prevent sign-in.

In the examples below, replace the `QuickLoginPlugin::make()…` expression inside the same environment check. Place `use` imports at the top of the file.

## Account identifiers

```php
QuickLoginPlugin::make()->users(emails: ['alex@example.test']);
QuickLoginPlugin::make()->users(['ivan', 'alex'], column: 'username');
QuickLoginPlugin::make()->users(['+0079991234567'], column: 'phone');
QuickLoginPlugin::make()->users(['1', '10'], column: 'id');
```

Specify one real user column and supply strings as stored, including the plus sign and any leading zeros. The application handles normalization. The selected identifier appears below the display name. If they match, the value appears once. The panel controls its regular sign-in form and guard. Arrow shortcuts work from the only visible field with `autocomplete="username"`, or from the only available email, tel or text field when no such autocomplete field exists.

## Role labels

**`roles()` is optional.** It adds labels to the login list, account switcher and top bar. The `users()` method lists the accounts and your application controls access. Grouping by organization also works without roles.

The sign-in page, top bar and switcher show the first label in the application's order. In both lists, the name and role pill share one line. Long names and roles truncate with an ellipsis. Select the pill with a chevron to see all roles in a popover above or below the account. The rows stay in place. Opening another role list closes the previous one. Click or tap a clipped single label to read it in full. On the sign-in form, use **Tab** to reach the role control. In the switcher, use **→** from the account row and **←** to return.

### No roles

If your application has no roles or you want to hide them, just specify the users.

```php
QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test']);
```

### Without an enum

If your `User` model uses the `Spatie\Permission\Traits\HasRoles` trait from Laravel Permission, you can display the assigned role names directly. The `getRoleNames()` method returns a collection and `all()` converts it to an array.

```php
use App\Models\User;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test'])
    ->roles(fn (User $user): array => $user->getRoleNames()->all());
```

If your application stores a single role in a string column such as `role`, read it directly from the user model.

```php
use App\Models\User;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test'])
    ->roles(fn (User $user): array => filled($user->role) ? [$user->role] : []);
```

The callback can return a string, an enum case or an array of either. Return `[]` to hide the label for a particular user.

### With an enum and Filament labels

`UserRole::class` refers to a PHP enum **in your application**. Create one if you want to show “Administrator” instead of `admin`. For example, put the following in `app/Enums/UserRole.php`.

```php
<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum UserRole: string implements HasLabel
{
    case Admin = 'admin';
    case Manager = 'manager';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Manager => 'Manager',
        };
    }
}
```

Pass the enum class in your panel provider.

```php
use App\Enums\UserRole;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test'])
    ->roles(UserRole::class);
```

The plugin calls `$user->getRoleNames()` and matches each name to an enum value. If Anna only has the `manager` role, only “Manager” appears next to her name. For a plain enum, the plugin matches case names.

If a role is missing from the enum or has no `HasLabel` label, the plugin displays the original role name. If your model has no `getRoleNames()` method, use a callback as shown above.

## Multiple organizations

Add `tenant()` when the application can identify one organization per account. The application supplies the `currentOrganization()` method in this example.

```php
use App\Models\User;

QuickLoginPlugin::make()
    ->users(['alex@example.test', 'anna@example.test', 'eva@example.test', 'hugo@example.test'])
    ->tenant(fn (User $user) => $user->currentOrganization());
```

Return an object with a `getKey()` method returning an integer or string, and a display name. An Eloquent model works. Return `null` when the application cannot resolve an organization. The entry shows “No organization is available for this account.” Use `tenants()` to offer a choice of organizations. The plugin groups accounts by key and checks membership again before login. A stale selection returns HTTP 403 and preserves the session.

### Choose an organization through Filament

```php
use App\Models\Organization;
use App\Models\User;

QuickLoginPlugin::make()
    ->users(fn () => ['ivan'], column: 'username')
    ->tenants()
    ->roles(fn (User $user, Organization $company) => $user->labelsFor($company));
```

Use `tenants()` on a native Filament tenant panel whose user model implements `HasTenants`. It is mutually exclusive with `tenant()`. An available pair must appear in `getTenants($panel)` and pass both `canAccessTenant()` and the panel access check. The plugin repeats these checks before signing in. Stale selections return 403 and preserve the session.

The example uses the application's `labelsFor()` method. The callback receives the organization model from the user's memberships, including any loaded pivot data. You can omit `roles()` or use a one-argument callback to show global labels. Selecting a pair opens the organization's start URL. The application manages memberships, authorization and data isolation. Filament's native menu remains available alongside Quick Login.

## User and organization names

The default is the `name` attribute. Models implementing `Filament\Models\Contracts\HasName` can override it with `getFilamentName()`. Each model controls its own display name without additional plugin configuration.

```php
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements HasName
{
    public function getFilamentName(): string
    {
        return trim($this->first_name.' '.$this->last_name) ?: $this->email;
    }
}

class Organization extends Model implements HasName
{
    public function getFilamentName(): string
    {
        return $this->company_name;
    }
}
```

The login page and top bar display names as plain text. With `tenant()`, a blank organization name disables quick login for its users. With `tenants()`, the organization key replaces a blank name.

## Workbench demo

Run these commands in a clone of the package repository.

```bash
composer install
composer workbench:build
composer workbench:serve
```

The build creates a local SQLite database with nine accounts in three organizations. On mobile, open **Quick login**. To use the password form, sign in with `alex@example.test` or `anna@example.test` and the password `password`. Use the Quick Login button to open the account list. Search for Northwind using the top bar search field. Use the avatar menu to open **Single-account panel**. As Zoe, you can check the current-account display and the empty state on a panel without organizations or roles.

To test SPA navigation and permissions, sign in as Alex Rivera, open **Alex-only dashboard**, change **Status** and switch to Anna Chen. Filament returns 403 at the same URL. [Open Workbench](http://127.0.0.1:8000/login)

In a separate session, open the [native Workbench panel](http://127.0.0.1:8000/native/login). Find `ivan` in **Meridian (north-hub)** and **Meridian (south-hub)**. Open `Manager +9` and `Dealer +1` before signing in, choose the second organization, then switch to the first in the top bar. For regular sign-in on this panel, use `ivan` and the password `password`.

## Checks

```bash
composer test
composer lint
composer analyse
bash .github/tests/workbench.sh
bash .github/tests/release.sh
```

The release check installs the package from an archive of the current `HEAD`. For browser tests, keep Workbench running and run the following in a second terminal.

```bash
playwright_dir=$(mktemp -d)
npm install --prefix "$playwright_dir" playwright
"$playwright_dir/node_modules/.bin/playwright" install chromium
NODE_PATH="$playwright_dir/node_modules" node tests/Browser/switcher.cjs
```

## License

[MIT](LICENSE)
