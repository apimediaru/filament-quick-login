<?php

namespace ApiMedia\FilamentQuickLogin;

use Closure;
use Filament\Auth\Pages\Login;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use UnitEnum;

use function Illuminate\Support\enum_value;

final class QuickLoginPlugin implements Plugin
{
    private const ID = 'quick-login';

    /** @var list<string>|Closure(): list<string> */
    private array|Closure $emails = [];

    /** @var class-string<UnitEnum>|Closure|null */
    private string|Closure|null $roles = null;

    private ?Closure $tenant = null;

    public static function make(): self
    {
        return app(self::class);
    }

    /** @param list<string>|Closure(): list<string> $emails */
    public function users(array|Closure $emails): self
    {
        $this->emails = $emails;

        return $this;
    }

    /**
     * @template TUser of Model&Authenticatable
     *
     * @param  class-string<UnitEnum>|Closure(TUser): (string|UnitEnum|list<string|UnitEnum>)  $roles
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
        $this->tenant = $tenant;

        return $this;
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

        if ($guard === null || ($emails = $this->allowedEmails()) === []) {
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

        $groups = [];

        foreach ($emails as $email) {
            $matches = $this->findUsers($guard, $email);
            $user = $matches[0] ?? null;
            $name = count($matches) === 1 && $user !== null ? Filament::getUserName($user) : null;
            $organization = $name === null ? null : $this->organization($user);
            $selection = null;
            $hint = match (true) {
                $user === null => __('filament-quick-login::login.missing'),
                count($matches) > 1 => __('filament-quick-login::login.duplicate'),
                ! $this->canAccess($user, $panel) => __('filament-quick-login::login.denied'),
                $this->tenant !== null && $organization === null => __('filament-quick-login::login.membership'),
                default => null,
            };

            if ($hint === null) {
                $selection = Crypt::encryptString(json_encode([
                    'panel' => $panel->getId(),
                    'guard' => $panel->getAuthGuard(),
                    'session' => $request->session()->token(),
                    'email' => $email,
                    'record' => $this->fingerprint($user),
                    'path' => $path,
                    'organization' => $organization['key'] ?? null,
                ], JSON_THROW_ON_ERROR));
            }

            $roles = count($matches) === 1 ? $this->roleLabels($user) : [];
            $current = $currentUser !== null && $user?->getAuthIdentifier() === $currentUser->getAuthIdentifier();
            $groupKey = serialize($organization['key'] ?? null);
            $groups[$groupKey]['name'] ??= $organization['name'] ?? null;
            $groups[$groupKey]['accounts'][] = compact('email', 'name', 'selection', 'hint', 'roles', 'current');
        }

        $currentOrganization = $this->organization($currentUser);

        return view($switcher ? 'filament-quick-login::switcher' : 'filament-quick-login::login', [
            'groups' => $groups,
            'action' => $panel->route(self::ID),
            'currentName' => $currentUser === null ? null : Filament::getUserName($currentUser),
            'currentOrganization' => $currentOrganization['name'] ?? null,
            'currentGroup' => array_search(serialize($currentOrganization['key'] ?? null), array_keys($groups), true) ?: 0,
            'currentRoles' => $this->roleLabels($currentUser),
            'query' => $request->server('QUERY_STRING', ''),
        ]);
    }

    /** @return array{key: int|string, name: string}|null */
    private function organization(?Authenticatable $user): ?array
    {
        if (! $user instanceof Model || $this->tenant === null) {
            return null;
        }

        $organization = ($this->tenant)($user);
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

        if ((! is_int($key) && ! is_string($key)) || $key === ''
            || ! is_string($name) || trim($name) === '') {
            return null;
        }

        return compact('key', 'name');
    }

    /** @return list<string|Htmlable> */
    private function roleLabels(?Authenticatable $user): array
    {
        if (! $user instanceof Model || $this->roles === null) {
            return [];
        }

        $cases = [];

        if ($this->roles instanceof Closure) {
            $roles = ($this->roles)($user);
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
            && ($choice['session'] ?? null) === $request->session()->token()
            && is_string($email = $choice['email'] ?? null)
            && in_array($email, $this->allowedEmails(), true),
            403,
        );

        $matches = $this->findUsers($guard, $email);
        abort_unless(count($matches) === 1, 403);

        $user = $matches[0];
        abort_unless(
            $this->canAccess($user, $panel) && $this->fingerprint($user) === ($choice['record'] ?? null),
            403,
        );

        $organization = $this->organization($user);
        abort_unless(
            ($this->tenant === null || $organization !== null)
                && ($organization['key'] ?? null) === ($choice['organization'] ?? null),
            403,
        );

        $path = $choice['path'] ?? null;
        $query = $request->input('query') ?? '';
        abort_unless($path === null || ($guard->check() && is_string($query)
            && ! preg_match('/[\x00-\x1f\x7f#]/', $query)), 403);

        $request->session()->forget(['_old_input', 'errors', 'url.intended', 'auth.password_confirmed_at']);

        if ($request->cookies->has($guard->getRecallerName())) {
            Cookie::expire($guard->getRecallerName());
        }

        $guard->login($user);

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
    private function allowedEmails(): array
    {
        $emails = $this->emails instanceof Closure ? ($this->emails)() : $this->emails;

        return array_values(array_unique($emails));
    }

    /** @return list<Model&Authenticatable> */
    private function findUsers(SessionGuard $guard, string $email): array
    {
        $provider = $guard->getProvider();
        assert($provider instanceof EloquentUserProvider);

        $model = $provider->createModel();
        $query = $model->newQuery();
        ($provider->getQueryCallback())?->__invoke($query);

        return array_values($query
            ->where($model->qualifyColumn('email'), $email)
            ->limit(2)
            ->useWritePdo()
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
