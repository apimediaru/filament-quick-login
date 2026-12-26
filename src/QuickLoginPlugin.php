<?php

namespace ApiMedia\FilamentQuickLogin;

use Closure;
use Filament\Auth\Pages\Login;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Filament\Support\Assets\Css;
use Filament\Support\Contracts\HasLabel;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Livewire\Livewire;
use LogicException;
use ReflectionFunction;
use UnitEnum;

use function Illuminate\Support\enum_value;

final class QuickLoginPlugin implements Plugin
{
    private const ID = 'quick-login';

    /** @var list<string>|Closure(): list<string> */
    private array|Closure $identifiers = [];

    private string $column = 'email';

    private bool $selectsTenant = false;

    /** @var class-string<UnitEnum>|Closure|null */
    private string|Closure|null $roles = null;

    private ?Closure $tenant = null;

    public static function make(): self
    {
        return app(self::class);
    }

    /** @param list<string>|Closure(): list<string> $emails */
    public function users(array|Closure $emails, string $column = 'email'): self
    {
        if (! preg_match('/\A[a-zA-Z_][a-zA-Z0-9_]*\z/', $column)) {
            throw new InvalidArgumentException('Quick Login users() requires a single column name.');
        }

        $this->identifiers = $emails;
        $this->column = $column;

        return $this;
    }

    /**
     * @template TUser of Model&Authenticatable
     * @template TTenant of Model
     *
     * @param  class-string<UnitEnum>|Closure(TUser): (string|UnitEnum|list<string|UnitEnum>)|Closure(TUser, TTenant): (string|UnitEnum|list<string|UnitEnum>)  $roles
     */
    public function roles(string|Closure $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @template TUser of Model&Authenticatable
     *
     * @param  Closure(TUser): (object|null)  $tenant
     */
    public function tenant(Closure $tenant): self
    {
        $this->checkTenantMode($this->selectsTenant);
        $this->tenant = $tenant;

        return $this;
    }

    public function tenants(): self
    {
        $this->checkTenantMode($this->tenant !== null);
        $this->selectsTenant = true;

        return $this;
    }

    private function checkTenantMode(bool $conflict): void
    {
        if ($conflict) {
            throw new LogicException('Quick Login tenant() and tenants() cannot be used together.');
        }
    }

    private function mode(): string
    {
        return match (true) {
            $this->selectsTenant => 'tenants',
            $this->tenant !== null => 'tenant',
            default => 'account',
        };
    }

    public function getId(): string
    {
        return self::ID;
    }

    public function register(Panel $panel): void
    {
        $panel->assets([
            Css::make('quick-login', __DIR__.'/../resources/css/quick-login.css'),
        ], package: 'apimediaru/filament-quick-login');

        $panel->routes(static function (): void {
            Route::post('/quick-login', static function (Request $request): RedirectResponse {
                $panel = Filament::getCurrentPanel();
                abort_unless($panel?->hasPlugin(self::ID), 403);

                $plugin = $panel->getPlugin(self::ID);
                abort_unless($plugin instanceof self, 403);

                return $plugin->login($panel, $request);
            })->middleware(PreventRequestForgery::class)->name(self::ID);
        });

        foreach ([
            PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE,
            PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
            PanelsRenderHook::TOPBAR_END,
        ] as $hook) {
            $panel->renderHook($hook, fn (): View|string => $this->render($panel, request(), $hook));
        }
    }

    public function boot(Panel $panel): void {}

    private function render(Panel $panel, Request $request, string $hook): View|string
    {
        $page = Livewire::current();
        if ($page instanceof Login && filled($page->userUndertakingMultiFactorAuthentication)) {
            return '';
        }

        $guard = $this->guard($panel, $request);

        if ($guard === null || ($identifiers = $this->allowedIdentifiers()) === []) {
            return '';
        }

        // Keep the mobile method selector before the password fields in the tab order.
        if ($hook === PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE) {
            return view('filament-quick-login::methods');
        }

        $switcher = $hook === PanelsRenderHook::TOPBAR_END;
        $path = null;
        $currentUser = null;

        if ($switcher) {
            if (! $request->isMethod('GET')) {
                // A topbar refresh must keep the controls from the original page GET.
                return view('filament-quick-login::switcher');
            }

            $currentUser = $guard->user();
            $path = $request->getBaseUrl().$request->getPathInfo();

            if ($currentUser === null || ! $request->routeIs($panel->generateRouteName('*'))
                || ! str_starts_with($path, '/') || str_starts_with($path, '//')
                || str_contains($path, '\\') || preg_match('/[\x00-\x20\x7f?#]/', $path)) {
                return '';
            }
        }

        $this->validateConfiguration($panel, $guard);
        $groups = [];
        $listedPairs = [];
        $activeTenant = $this->selectsTenant ? Filament::getTenant() : null;
        $currentOrganization = $this->organization($currentUser);
        $currentTenantForRoles = null;

        if ($activeTenant !== null) {
            $currentOrganization = $this->organizationDetails($activeTenant, useKeyForBlankName: true);
            if ($currentUser instanceof Model && $this->canAccess($currentUser, $panel)) {
                $currentTenantForRoles = $this->availableTenants($currentUser, $panel)[$currentOrganization['key'] ?? ''] ?? null;
            }
        }

        foreach ($identifiers as $identifier) {
            $matches = $this->findUsers($guard, $identifier);
            $user = count($matches) === 1 ? $matches[0] : null;
            $name = $this->accountName($user);
            $hint = match (true) {
                count($matches) > 1 => __('filament-quick-login::login.duplicate'),
                $user === null => __('filament-quick-login::login.missing'),
                ! $this->canAccess($user, $panel) => __('filament-quick-login::login.denied'),
                default => null,
            };

            $choices = [[$this->organization($user), null]];
            if ($this->selectsTenant && $user !== null && $hint === null) {
                $choices = [];
                foreach ($this->availableTenants($user, $panel) as $tenant) {
                    $choices[] = [$this->organizationDetails($tenant, useKeyForBlankName: true), $tenant];
                }
                if ($choices === []) {
                    $hint = __('filament-quick-login::login.no_tenants');
                    $choices = [[null, null]];
                }
            } elseif ($this->tenant !== null && $choices[0][0] === null && $hint === null) {
                $hint = __('filament-quick-login::login.no_organization');
            }

            foreach ($choices as [$organization, $tenant]) {
                $key = $organization['key'] ?? null;
                $groupKey = serialize($key);

                if ($tenant !== null && $user !== null) {
                    $userKey = (string) $user->getAuthIdentifier();
                    if (isset($listedPairs[$groupKey][$userKey])) {
                        continue;
                    }
                    $listedPairs[$groupKey][$userKey] = true;
                }

                $current = $currentUser !== null && $user?->getAuthIdentifier() === $currentUser->getAuthIdentifier()
                    && (! $this->selectsTenant || $key === ($currentOrganization['key'] ?? null));
                $selection = $user !== null && $hint === null && ! $current
                    ? Crypt::encryptString(json_encode([
                        'panel' => $panel->getId(),
                        'guard' => $panel->getAuthGuard(),
                        'session' => $request->session()->getId(),
                        'token' => $request->session()->token(),
                        'mode' => $this->mode(),
                        'column' => $this->column,
                        'identifier' => $identifier,
                        'record' => $this->fingerprint($user),
                        'path' => $path,
                        'organization' => $key,
                    ], JSON_THROW_ON_ERROR))
                    : null;
                $roles = $this->roleLabels($user, $tenant);

                $groups[$groupKey]['name'] ??= $organization['name'] ?? null;
                $groups[$groupKey]['tenant'] ??= $tenant;
                $groups[$groupKey]['accounts'][] = compact('identifier', 'name', 'selection', 'hint', 'roles', 'current');
            }
        }

        $currentKey = serialize($currentOrganization['key'] ?? null);
        $currentName = $this->accountName($currentUser);
        $currentIdentifier = $currentUser instanceof Model ? $currentUser->getRawOriginal($this->column) : null;
        $currentIdentifier = is_string($currentIdentifier) || is_int($currentIdentifier) ? (string) $currentIdentifier : '';
        $currentRoles = $this->roleLabels($currentUser, $currentTenantForRoles);

        if ($switcher && ! in_array(true, array_column($groups[$currentKey]['accounts'] ?? [], 'current'), true)) {
            $groups[$currentKey]['name'] ??= $currentOrganization['name'] ?? null;
            $groups[$currentKey]['tenant'] ??= $activeTenant;
            $groups[$currentKey]['accounts'] ??= [];
            array_unshift($groups[$currentKey]['accounts'], [
                'identifier' => $currentIdentifier,
                'name' => $currentName,
                'selection' => null,
                'hint' => null,
                'roles' => $currentRoles,
                'current' => true,
            ]);
        }

        if ($this->selectsTenant) {
            $tenantNames = [];
            foreach ($groups as $key => $group) {
                if ($group['tenant'] !== null) {
                    $tenantNames[$group['name']][$key] = $group['tenant'];
                }
            }
            foreach ($tenantNames as $name => $tenants) {
                if (count($tenants) < 2) {
                    continue;
                }

                $slugs = [];
                foreach ($tenants as $key => $tenant) {
                    $attribute = $panel->getTenantSlugAttribute() ?? $tenant->getRouteKeyName();
                    $slugs[$key] = (string) $tenant->getAttribute($attribute);
                }
                $uniqueSlugs = count(array_unique($slugs)) === count($slugs) && ! in_array('', $slugs, true);

                foreach ($tenants as $key => $tenant) {
                    $suffix = '('.($uniqueSlugs ? $slugs[$key] : $tenant->getKey()).')';
                    if (isset($groups[$key])) {
                        $groups[$key]['name'] = $name.' '.$suffix;
                    }
                }
            }
        }

        $availableGroups = [];
        $unavailableAccounts = [];
        $hasChoices = false;
        foreach ($groups as $key => $group) {
            foreach ($group['accounts'] as $account) {
                if ($account['hint'] !== null && ! $account['current']) {
                    $unavailableAccounts[] = $account;

                    continue;
                }

                $availableGroups[$key]['name'] = $group['name'];
                $availableGroups[$key]['accounts'][] = $account;
                $hasChoices = $hasChoices || $account['selection'] !== null;
            }
        }

        return view($switcher ? 'filament-quick-login::switcher' : 'filament-quick-login::login', [
            'groups' => $availableGroups,
            'unavailableAccounts' => $unavailableAccounts,
            'hasChoices' => $hasChoices,
            'action' => $panel->route(self::ID),
            'currentLabel' => $currentName ?? $currentIdentifier,
            'currentIdentifier' => $currentName === null || $currentIdentifier === $currentName ? '' : $currentIdentifier,
            'currentRoles' => $currentRoles,
            'query' => $request->server('QUERY_STRING', ''),
        ]);
    }

    private function accountName(?Authenticatable $user): ?string
    {
        if (! $user instanceof Model || (! $user instanceof HasName && blank($user->getAttributeValue('name')))) {
            return null;
        }

        $name = Filament::getUserName($user);

        return filled($name) ? $name : null;
    }

    /** @return array<int|string, Model> */
    private function availableTenants(Model&Authenticatable $user, Panel $panel): array
    {
        if (! $user instanceof HasTenants) {
            throw new LogicException('Quick Login tenants() requires the user model to implement Filament HasTenants.');
        }

        $tenantModel = $panel->getTenantModel();
        $available = [];
        foreach ($user->getTenants($panel) as $tenant) {
            if ($tenantModel === null || ! $tenant instanceof $tenantModel) {
                continue;
            }

            $key = $tenant->getKey();
            if ((is_int($key) || (is_string($key) && $key !== '')) && ! isset($available[$key]) && $user->canAccessTenant($tenant)) {
                $available[$key] = $tenant;
            }
        }

        return $available;
    }

    /** @return array{key: int|string, name: string}|null */
    private function organization(?Authenticatable $user): ?array
    {
        if (! $user instanceof Model || $this->tenant === null) {
            return null;
        }

        return $this->organizationDetails(($this->tenant)($user));
    }

    /** @return array{key: int|string, name: string}|null */
    private function organizationDetails(mixed $organization, bool $useKeyForBlankName = false): ?array
    {
        if (! is_object($organization) || ! is_callable([$organization, 'getKey'])) {
            return null;
        }

        $key = $organization->getKey();
        $name = $organization instanceof HasName
            ? $organization->getFilamentName()
            : ($organization->name ?? null);

        if ($name instanceof Htmlable) {
            $name = html_entity_decode(strip_tags($name->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if ((! is_int($key) && ! is_string($key)) || $key === '') {
            return null;
        }

        if (! is_string($name) || trim($name) === '') {
            if (! $useKeyForBlankName) {
                return null;
            }

            $name = (string) $key;
        }

        return compact('key', 'name');
    }

    /** @return list<string|Htmlable> */
    private function roleLabels(?Authenticatable $user, ?Model $tenant): array
    {
        if (! $user instanceof Model || $this->roles === null) {
            return [];
        }

        $cases = [];

        if ($this->roles instanceof Closure) {
            $callback = new ReflectionFunction($this->roles);
            if ($tenant === null && $callback->getNumberOfRequiredParameters() > 1) {
                return [];
            }

            $roles = $tenant !== null && ($callback->getNumberOfParameters() > 1 || $callback->isVariadic())
                ? ($this->roles)($user, $tenant)
                : ($this->roles)($user);
            $roles = is_array($roles) ? $roles : [$roles];
        } elseif (method_exists($user, 'getRoleNames')) {
            $roles = $user->getRoleNames();

            foreach ($this->roles::cases() as $case) {
                $cases[enum_value($case)] = $case;
            }
        } else {
            return [];
        }

        $labels = [];

        foreach ($roles as $role) {
            $name = (string) enum_value($role);
            $case = $cases[$name] ?? $role;
            $labels[] = $case instanceof HasLabel ? ($case->getLabel() ?? $name) : $name;
        }

        return $labels;
    }

    private function login(Panel $panel, Request $request): RedirectResponse
    {
        $guard = $this->guard($panel, $request);
        $selection = $request->input('selection');
        abort_unless($guard !== null && is_string($selection), 403);

        try {
            $choice = json_decode(Crypt::decryptString($selection), true);
        } catch (DecryptException) {
            abort(403);
        }

        abort_unless(
            is_array($choice)
            && ($choice['panel'] ?? null) === $panel->getId()
            && ($choice['guard'] ?? null) === $panel->getAuthGuard()
            && ($choice['session'] ?? null) === $request->session()->getId()
            && ($choice['token'] ?? null) === $request->session()->token()
            && ($choice['mode'] ?? null) === $this->mode()
            && ($choice['column'] ?? null) === $this->column
            && is_string($identifier = $choice['identifier'] ?? null)
            && in_array($identifier, $this->allowedIdentifiers(), true),
            403,
        );

        $this->validateConfiguration($panel, $guard);
        $matches = $this->findUsers($guard, $identifier);
        abort_unless(count($matches) === 1, 403);

        $user = $matches[0];
        abort_unless(
            $this->canAccess($user, $panel) && $this->fingerprint($user) === ($choice['record'] ?? null),
            403,
        );

        $key = $choice['organization'] ?? null;
        $selectedTenant = null;

        if ($this->selectsTenant) {
            abort_unless(is_int($key) || is_string($key), 403);
            $selectedTenant = $this->availableTenants($user, $panel)[$key] ?? null;
            abort_unless($selectedTenant !== null, 403);
        } else {
            $organization = $this->organization($user);
            abort_unless(
                ($this->tenant === null || $organization !== null) && ($organization['key'] ?? null) === $key,
                403,
            );
        }

        $path = $choice['path'] ?? null;
        $query = $request->input('query') ?? '';
        if ($path !== null) {
            abort_unless($guard->check(), 403);
            if ($selectedTenant === null) {
                abort_unless(is_string($query) && ! preg_match('/[\x00-\x1f\x7f#]/', $query), 403);
            }
        }

        $request->session()->forget(['_old_input', 'errors', 'url.intended', 'auth.password_confirmed_at']);

        if ($request->cookies->has($guard->getRecallerName())) {
            Cookie::expire($guard->getRecallerName());
        }

        $guard->login($user);

        if ($selectedTenant !== null) {
            return new RedirectResponse($panel->getUrl($selectedTenant) ?? '/', 303, ['Cache-Control' => 'no-store']);
        }

        if ($path !== null) {
            return new RedirectResponse($path.($query === '' ? '' : '?'.$query), 303, ['Cache-Control' => 'no-store']);
        }

        return redirect()->to($panel->getUrl() ?? '/');
    }

    private function guard(Panel $panel, Request $request): ?SessionGuard
    {
        if (! app()->environment('local') || config('app.env') !== 'local'
            || Filament::getCurrentPanel() !== $panel || ! $panel->hasLogin()
            || ! $request->hasSession()) {
            return null;
        }

        $guard = $panel->auth();

        return $guard instanceof SessionGuard && $guard->getProvider() instanceof EloquentUserProvider ? $guard : null;
    }

    /** @return list<string> */
    private function allowedIdentifiers(): array
    {
        $identifiers = $this->identifiers instanceof Closure ? ($this->identifiers)() : $this->identifiers;

        return array_values(array_unique($identifiers));
    }

    private function validateConfiguration(Panel $panel, SessionGuard $guard): void
    {
        $provider = $guard->getProvider();
        assert($provider instanceof EloquentUserProvider);

        if ($this->selectsTenant && ! $panel->hasTenancy()) {
            throw new LogicException('Quick Login tenants() requires a panel with native Filament tenancy.');
        }

        $model = $provider->createModel();
        if ($this->selectsTenant && ! $model instanceof HasTenants) {
            throw new LogicException('Quick Login tenants() requires the user model to implement Filament HasTenants.');
        }

        if (! in_array($this->column, $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable()), true)) {
            throw new LogicException("Quick Login users() column [{$this->column}] does not exist on [{$model->getTable()}].");
        }
    }

    /** @return list<Model&Authenticatable> */
    private function findUsers(SessionGuard $guard, string $identifier): array
    {
        $provider = $guard->getProvider();
        assert($provider instanceof EloquentUserProvider);

        $model = $provider->createModel();
        $query = $model->newQuery();
        ($provider->getQueryCallback())?->__invoke($query);

        return array_values($query
            ->limit(2)
            ->useWritePdo()
            // Apply model scopes first so they cannot remove the mandatory identifier scope.
            ->applyScopes()
            ->withoutGlobalScopes()
            // Eloquent groups preceding OR predicates when it applies this scope.
            ->withGlobalScope(self::class, fn (Builder $builder) => $builder
                ->where($model->qualifyColumn($this->column), $identifier))
            ->get()
            ->all());
    }

    private function canAccess(Model&Authenticatable $user, Panel $panel): bool
    {
        return ! ($user instanceof FilamentUser) || $user->canAccessPanel($panel);
    }

    private function fingerprint(Model $user): string
    {
        $attributes = $user->getRawOriginal();
        ksort($attributes);

        return hash('sha256', serialize([$user::class, $user->getConnection()->getName(), $user->getTable(), $attributes]));
    }
}
