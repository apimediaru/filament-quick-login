# Changelog

## v0.3.0

- Quick Login uses a dedicated top-bar button beside Filament's profile menu. The desktop button shows the account with a compact role summary or identifier. Mobile uses an icon and displays full account details in the switcher.
- The switcher marks the current account or account–organization pair and excludes it from sign-in actions. The current user's other available organizations remain selectable, and role lists open independently.
- Sign-in and switching share the same account rows. A compact pill next to the name combines the first role, count and disclosure arrow. A popover displays all roles without shifting the account list. Desktop keyboard hints stay below the list.
- Unavailable accounts show specific reasons in a disclosure that opens automatically when there are no available options. The switcher keeps the current account visible.
- Existing `users()`, `tenant()`, `tenants()` and `roles()` configurations continue to work. Republish the package CSS with `php artisan filament:assets` after updating.

[GitHub release for v0.3.0](https://github.com/apimediaru/filament-quick-login/releases/tag/v0.3.0)
