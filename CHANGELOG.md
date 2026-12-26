# Changelog

## v0.3.0

- Quick Login uses a dedicated top-bar button beside Filament's profile menu. The desktop button shows the account with a compact role summary or identifier. Mobile uses an icon and displays full account details in the switcher.
- The switcher marks the current account or account–organization pair and excludes it from sign-in actions. The current user's other available organizations remain selectable, and role lists open independently.
- Unavailable accounts show specific reasons. The switcher keeps the current account visible when no other choices are available.
- Existing `users()`, `tenant()`, `tenants()` and `roles()` configurations continue to work. Republish the package CSS with `php artisan filament:assets` after updating.

[GitHub release for v0.3.0](https://github.com/apimediaru/filament-quick-login/releases/tag/v0.3.0)
