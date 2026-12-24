<?php

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\UserWithEmailAuthentication;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\UserWithFilamentName;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\UserWithRoleNames;
use ApiMedia\FilamentQuickLogin\Workbench\DemoUsersSeeder;
use ApiMedia\FilamentQuickLogin\Workbench\Organization;
use ApiMedia\FilamentQuickLogin\Workbench\User;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Auth\MultiFactor\Email\Notifications\VerifyEmailAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Models\Contracts\HasName;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

function localWorkbench(): void
{
    app()->instance('env', 'local');
    config(['app.env' => 'local']);
}

function workbenchPlugin(): QuickLoginPlugin
{
    return Filament::getPanel('workbench')->getPlugin('quick-login');
}

function accountSelection(TestResponse $page, string $email = 'alex@example.test'): string
{
    $document = new DOMDocument;
    $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $xpath = new DOMXPath($document);

    return $xpath->evaluate("string(//button[@name='selection'][contains(., '$email')]/@value)");
}

beforeEach(function (): void {
    $this->seed(DemoUsersSeeder::class);
    localWorkbench();
});

enum BackedWorkbenchRole: string implements HasLabel
{
    case Admin = 'administrator';

    case Reviewer = 'reviewer';

    case Unassigned = 'unassigned';

    public function getLabel(): ?string
    {
        return match ($this) {
            self::Admin => 'Panel administrator',
            self::Reviewer => null,
            self::Unassigned => 'Unassigned role',
        };
    }
}

enum UnitWorkbenchRole implements HasLabel
{
    case Administrator;

    public function getLabel(): string
    {
        return 'Unit administrator';
    }
}

enum PlainWorkbenchRole
{
    case Auditor;
}

it('labels actual role names from a Spatie-compatible model', function (
    string $enum, array $names, string $labels,
): void {
    User::query()->where('email', 'alex@example.test')->sole()->update(['demo_roles' => $names]);
    config(['auth.providers.workbench.model' => UserWithRoleNames::class]);
    Filament::getPanel('other')->getPlugin('quick-login')->users(['alex@example.test'])->roles($enum);

    $this->get('/other/login')->assertOk()->assertSeeText($labels)->assertDontSee('Unassigned role');
})->with([
    'backed enum including null label and unknown name' => [
        BackedWorkbenchRole::class, ['administrator', 'reviewer', 'legacy'], 'Panel administrator, reviewer, legacy',
    ],
    'unit enum' => [UnitWorkbenchRole::class, ['Administrator'], 'Unit administrator'],
    'enum without HasLabel' => [PlainWorkbenchRole::class, ['Auditor'], 'Auditor'],
]);

it('accepts a single role or a list from a callback without Spatie', function (
    string|UnitEnum|array $roles, string $labels,
): void {
    workbenchPlugin()->users(['alex@example.test'])->roles(function (User $user) use ($roles) {
        expect($user->email)->toBe('alex@example.test');

        return $roles;
    });

    $this->get('/login')->assertOk()->assertSeeText($labels);
})->with([
    'single string' => ['Independent reviewer', 'Independent reviewer'],
    'single enum' => [BackedWorkbenchRole::Admin, 'Panel administrator'],
    'mixed list' => [['<legacy>', PlainWorkbenchRole::Auditor, BackedWorkbenchRole::Reviewer], '<legacy>, Auditor, reviewer'],
]);

it('lists all roles per allowed account and keeps role data unchanged when logging in', function (): void {
    User::query()->create([
        'name' => 'Outside Allowlist',
        'email' => 'outside@example.test',
        'password' => Hash::make('password'),
        'demo_roles' => ['Administrator'],
    ]);
    $before = User::query()->get()->map->getRawOriginal()->all();
    $page = $this->get('/login')->assertOk()
        ->assertSeeText('Administrator, Reviewer')
        ->assertDontSee('outside@example.test');
    $alex = accountSelection($page);
    $anna = accountSelection($page, 'anna@example.test');

    expect($alex)->not->toBeEmpty()
        ->and($anna)->not->toBeEmpty()->not->toBe($alex)
        ->and(accountSelection($page, 'outside@example.test'))->toBeEmpty();

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/quick-login', ['_token' => session()->token(), 'selection' => $alex])
        ->assertRedirect('/');

    $this->get('/')->assertOk()->assertSee('id="fi-quick-login-current-roles"', false)
        ->assertSeeText('Administrator, Reviewer');
    expect(User::query()->get()->map->getRawOriginal()->all())->toBe($before);
});

it('keeps accounts selectable when roles are omitted or unsupported', function (bool $configureRoles): void {
    if ($configureRoles) {
        workbenchPlugin()->roles(BackedWorkbenchRole::class);
    }

    $page = $this->get($configureRoles ? '/login' : '/other/login')
        ->assertOk()->assertDontSee('fi-quick-login-roles"', false);
    if (! $configureRoles) {
        $page->assertDontSee('class="fi-quick-login-organization"', false);
    }
    expect(accountSelection($page))->not->toBeEmpty();
})->with(['omitted' => false, 'unsupported' => true]);

it('shows existing accounts from an array on the first login page and disables missing accounts', function (): void {
    workbenchPlugin()->users(['alex@example.test', 'missing@example.test']);

    $before = User::query()->get()->map->getRawOriginal()->all();

    $page = $this->get('/login')
        ->assertOk()
        ->assertSee('Alex Rivera')
        ->assertSee('alex@example.test')
        ->assertSee('missing@example.test')
        ->assertSee('Run the application seeder to create this account.')
        ->assertDontSee('Anna Chen');

    expect(accountSelection($page))->not->toBeEmpty()
        ->and(accountSelection($page, 'missing@example.test'))->toBeEmpty()
        ->and(User::query()->get()->map->getRawOriginal()->all())->toBe($before);
});

it('evaluates a list supplied by a closure and hides the component for an empty list', function (): void {
    $emails = ['anna@example.test'];
    workbenchPlugin()->users(function () use (&$emails): array {
        return $emails;
    });

    $this->get('/login')->assertOk()->assertSee('Anna Chen')->assertDontSee('Alex Rivera');

    $emails = [];
    $this->get('/login')->assertOk()->assertDontSee('id="fi-quick-login-heading"', false);
});

it('logs in through the panel guard, regenerates the session and opens the dashboard without modifying users', function (): void {
    $before = User::query()->get()->map->getRawOriginal()->all();
    $user = User::query()->where('email', 'alex@example.test')->sole();
    $selection = accountSelection($this->get('/login')->assertOk());
    $token = session()->token();
    $sessionId = session()->getId();

    $this->withCookie(config('session.cookie'), $sessionId)
        ->withSession(['url.intended' => url('/another-page')])
        ->post('/quick-login', ['_token' => $token, 'selection' => $selection])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($user, 'workbench');
    $this->assertGuest('web');
    expect(session()->getId())->not->toBe($sessionId)
        ->and(session()->token())->not->toBe($token)
        ->and(User::query()->get()->map->getRawOriginal()->all())->toBe($before);

    Auth::forgetGuards();
    $this->withCookie(config('session.cookie'), session()->getId())->get('/')->assertOk()->assertSee('Dashboard');
    $this->assertAuthenticatedAs($user, 'workbench');
});

it('rejects altered, cross-panel and cross-session selections and preserves the previous session', function (): void {
    $selection = accountSelection($this->get('/login')->assertOk());
    expect($selection)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();
    $previous = User::query()->where('email', 'anna@example.test')->sole();
    $this->withCookie(config('session.cookie'), $sessionId)
        ->withSession([Auth::guard('workbench')->getName() => $previous->getAuthIdentifier()]);

    $this->post('/quick-login', ['_token' => $token, 'selection' => 'anna@example.test'])->assertForbidden();
    $this->post('/quick-login', ['_token' => $token, 'selection' => 'x'.$selection])->assertForbidden();
    $this->post('/other/quick-login', ['_token' => $token, 'selection' => $selection])->assertForbidden();
    $this->assertAuthenticatedAs($previous, 'workbench');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);

    session()->regenerate();
    session()->save();
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/quick-login', ['_token' => session()->token(), 'selection' => $selection])->assertForbidden();
    $this->assertAuthenticatedAs($previous, 'workbench');
});

it('rejects the selection when the account or its eligibility has changed since rendering', function (string $change): void {
    $user = User::query()->where('email', 'alex@example.test')->sole();
    $emails = ['alex@example.test'];
    workbenchPlugin()->users(function () use (&$emails): array {
        return $emails;
    });

    $selection = accountSelection($this->get('/login')->assertOk());
    expect($selection)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();

    match ($change) {
        'duplicate' => $user->replicate()->save(),
        'access revoked' => $user->update(['can_access_panel' => false]),
        'email removed' => $emails = [],
        'user deleted' => $user->delete(),
        'record updated' => $user->update(['name' => 'Changed Name']),
        'user recreated' => (function () use ($user): void {
            $user->delete();
            $user->replicate()->save();
        })(),
        'primary key reused' => (function () use ($user): void {
            $attributes = $user->getRawOriginal();
            $user->delete();
            User::query()->insert([...$attributes, 'created_at' => '2025-01-01 10:00:00']);
        })(),
    };

    $previous = User::query()->where('email', 'anna@example.test')->sole();
    $this->withCookie(config('session.cookie'), $sessionId)
        ->withSession([Auth::guard('workbench')->getName() => $previous->getAuthIdentifier()])
        ->post('/quick-login', ['_token' => $token, 'selection' => $selection])
        ->assertForbidden();

    $this->assertAuthenticatedAs($previous, 'workbench');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);
})->with(['duplicate', 'access revoked', 'email removed', 'user deleted', 'record updated', 'user recreated', 'primary key reused']);

it('does not make ambiguous or denied accounts selectable', function (): void {
    $user = User::query()->where('email', 'alex@example.test')->sole();
    $user->replicate()->save();
    User::query()->where('email', 'anna@example.test')->update(['can_access_panel' => false]);

    $page = $this->get('/login')->assertOk()
        ->assertSee('More than one account matches this email.')
        ->assertSee('This account cannot access this panel.');

    expect(accountSelection($page))->toBeEmpty()
        ->and(accountSelection($page, 'anna@example.test'))->toBeEmpty();
});

it('hides quick login and refuses previously issued selections outside local', function (): void {
    $selection = accountSelection($this->get('/login')->assertOk());
    expect($selection)->not->toBeEmpty();
    app()->instance('env', 'production');
    config(['app.env' => 'production']);

    $this->get('/login')->assertOk()->assertDontSee('id="fi-quick-login-heading"', false);
    $this->post('/quick-login', ['_token' => session()->token(), 'selection' => $selection])->assertForbidden();
    $this->assertGuest('workbench');
});

it('requires a valid CSRF token for a quick login request', function (): void {
    $selection = accountSelection($this->get('/login')->assertOk());
    expect($selection)->not->toBeEmpty();

    $this->post('/quick-login', ['selection' => $selection])->assertStatus(419);
    $this->assertGuest('workbench');
});

it('keeps the normal Filament password login available for users outside the list', function (): void {
    workbenchPlugin()->users([]);
    $user = User::query()->create([
        'name' => 'Outside Allowlist',
        'email' => 'outside@example.test',
        'password' => Hash::make('normal-password'),
    ]);

    $this->get('/login')->assertOk();
    Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', 'normal-password')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($user, 'workbench');
});

it('leaves the second factor entirely to Filament during password login', function (): void {
    Notification::fake();
    config(['auth.providers.workbench.model' => UserWithEmailAuthentication::class]);
    Filament::getPanel('workbench')->multiFactorAuthentication(EmailAuthentication::make());
    workbenchPlugin()->tenant(fn () => null)->roles(fn () => []);

    $this->get('/login')->assertOk()->assertSee('fi-quick-login-tabs');
    // Livewire's test requests skip the session middleware required by the plugin.
    Livewire::listen('render', fn () => request()->setLaravelSession(session()->driver()));
    $login = Livewire::test(Login::class)
        ->assertSee('fi-quick-login-card', false)
        ->set('data.email', 'alex@example.test')
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertSee('id="multiFactorChallengeForm"', false)
        ->assertDontSee('fi-quick-login-tabs', false)
        ->assertDontSee('fi-quick-login-card', false);

    $this->assertGuest('workbench');
    $user = UserWithEmailAuthentication::query()->where('email', 'alex@example.test')->sole();
    $code = Notification::sent($user, VerifyEmailAuthentication::class)->sole()->code;
    $login->set('data.multiFactor.email_code.code', $code === '000000' ? '111111' : '000000')
        ->call('authenticate')
        ->assertHasErrors(['data.multiFactor.email_code.code'])
        ->assertDontSee('fi-quick-login-card', false);

    $this->assertGuest('workbench');
    $login->set('data.multiFactor.email_code.code', $code)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect('/');
    $this->assertAuthenticatedAs($user, 'workbench');
});

it('switches from the header and returns to the original page for authorization as the new user', function (): void {
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $zoe = User::query()->where('email', 'zoe@example.test')->sole();
    $this->actingAs($alex, 'workbench');

    $page = $this->get('/alex-only?filters%5Bstatus%5D=open')->assertOk()
        ->assertSee('Switch account: Alex Rivera')
        ->assertSee('Zoe Novak');
    $selection = accountSelection($page, $zoe->email);
    expect($selection)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();
    $memberships = DB::table('workbench_memberships')->get()->toArray();
    $before = User::query()->get()->map->getRawOriginal()->all();

    $recaller = Auth::guard('workbench')->getRecallerName();
    $this->withCookie(config('session.cookie'), $sessionId)
        ->withCookie($recaller, 'previous-remember-cookie')
        ->withSession(['_old_input' => ['draft' => 'previous input']])
        ->post('/quick-login', [
            '_token' => $token,
            'selection' => $selection,
            'query' => 'filters%5Bstatus%5D=closed&next=//example.test',
            'return' => '/other',
        ])
        ->assertStatus(303)
        ->assertHeader('Location', '/alex-only?filters%5Bstatus%5D=closed&next=//example.test')
        ->assertSessionMissing('_old_input')
        ->assertCookieExpired($recaller);

    expect(session()->getId())->not->toBe($sessionId)
        ->and(session()->token())->not->toBe($token)
        ->and(User::query()->get()->map->getRawOriginal()->all())->toBe($before);

    expect(DB::table('workbench_memberships')->get()->toArray())->toEqual($memberships);

    Auth::forgetGuards();
    $this->withCookie(config('session.cookie'), session()->getId())
        ->get('/alex-only?filters%5Bstatus%5D=closed&next=//example.test')->assertForbidden();
    $this->assertAuthenticatedAs($zoe, 'workbench');
    $this->assertGuest('web');
});

it('preserves the current session when a header selection is refused', function (string $change): void {
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $anna = User::query()->where('email', 'anna@example.test')->sole();
    $this->actingAs($alex, 'workbench');

    $selection = accountSelection($this->get('/')->assertOk(), $anna->email);
    expect($selection)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();

    $endpoint = '/quick-login';
    $query = 'filters%5Bstatus%5D=open';
    match ($change) {
        'access revoked' => $anna->update(['can_access_panel' => false]),
        'email removed' => workbenchPlugin()->users([$alex->email]),
        'user deleted' => $anna->delete(),
        'different panel' => $endpoint = '/other/quick-login',
        'non-local' => config(['app.env' => 'production']),
        'invalid query' => $query = "test\r\nLocation: https://example.test",
    };

    if ($change === 'non-local') {
        $this->get('/')->assertOk()->assertDontSee('Switch account: Alex Rivera');
    }

    $this->withCookie(config('session.cookie'), $sessionId)
        ->post($endpoint, ['_token' => $token, 'selection' => $selection, 'query' => $query])
        ->assertForbidden();

    $this->assertAuthenticatedAs($alex, 'workbench');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);
})->with(['access revoked', 'email removed', 'user deleted', 'different panel', 'non-local', 'invalid query']);

it('uses the panel language and shows initials and the active account', function (): void {
    app()->setLocale('ru');
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $alex->update(['name' => 'Алексей Орлов']);

    $this->get('/login')->assertOk()
        ->assertSeeText('Быстрый вход')->assertSeeText('Выбрать аккаунт')->assertSeeText('По почте')->assertSeeText('АО')
        ->assertDontSee('aria-current="true"', false);

    $page = $this->actingAs($alex, 'workbench')->get('/')->assertOk()
        ->assertSeeText('Сменить пользователя')->assertSee('Сменить пользователя: Алексей Орлов');
    $document = new DOMDocument;
    $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $active = (new DOMXPath($document))->query('//button[@name="selection" and @aria-current="true"]');
    expect($active->length)->toBe(1)
        ->and($active->item(0)->textContent)->toContain('alex@example.test');
});

it('uses Filament names for the account and organization on login and in the header', function (): void {
    config(['auth.providers.workbench.model' => UserWithFilamentName::class]);
    $company = new class extends Model implements HasName
    {
        public function getFilamentName(): string
        {
            return $this->company_name;
        }
    };
    $company->forceFill(['id' => 1, 'name' => 'Internal name', 'company_name' => 'Public company']);
    Filament::getPanel('other')->getPlugin('quick-login')
        ->users(['alex@example.test'])->tenant(fn () => $company);

    $page = $this->get('/other/login')->assertOk()
        ->assertSeeText('Operator alex')->assertSeeText('Public company')
        ->assertDontSeeText('Alex Rivera')->assertDontSeeText('Internal name');
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/other/quick-login', ['_token' => session()->token(), 'selection' => accountSelection($page)])
        ->assertRedirect('/other');

    $this->get('/other')->assertOk()
        ->assertSee('Switch account: Operator alex')
        ->assertSee('class="fi-quick-login-current-organization">Public company</span>', false)
        ->assertDontSeeText('Internal name');
});

it('displays an HTML organization name as escaped text for a non-model tenant', function (): void {
    if (! (new ReflectionMethod(HasName::class, 'getFilamentName'))->getReturnType() instanceof ReflectionUnionType) {
        $this->markTestSkipped('This Filament version only supports string names.');
    }

    workbenchPlugin()->tenant(fn () => new class implements HasName
    {
        public function getKey(): string
        {
            return 'company';
        }

        public function getFilamentName(): HtmlString
        {
            return new HtmlString('<b>North &amp; South</b>');
        }
    });

    $page = $this->get('/login')->assertOk()
        ->assertSeeText('North & South')->assertDontSee('<b>North &amp; South</b>', false);
    expect(accountSelection($page))->not->toBeEmpty();
});

it('rejects a blank Filament organization name even when the name attribute exists', function (): void {
    $company = new class implements HasName
    {
        public string $name = 'Internal name';

        public string $title = 'Public company';

        public function getKey(): int
        {
            return 1;
        }

        public function getFilamentName(): string
        {
            return $this->title;
        }
    };
    workbenchPlugin()->tenant(fn () => $company);
    $selection = accountSelection($this->get('/login')->assertOk());
    expect($selection)->not->toBeEmpty();

    $company->title = '  ';
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/quick-login', ['_token' => session()->token(), 'selection' => $selection])
        ->assertForbidden();
    $this->assertGuest('workbench');
    $page = $this->get('/login')->assertOk()->assertDontSeeText('Internal name');
    expect(accountSelection($page))->toBeEmpty();
});

it('cycles four group colors in the same order on login and in the switcher', function (): void {
    $emails = ['eva@example.test', 'alex@example.test', 'anna@example.test', 'dan@example.test', 'zoe@example.test'];
    workbenchPlugin()->users($emails)->tenant(fn (User $user): User => $user);

    $groups = [];
    foreach ([0, 1, 2, 3, 0] as $index => $color) {
        $groups[] = 'class="fi-quick-login-group" data-color="'.$color.'"';
        $groups[] = $emails[$index];
    }

    $this->get('/login')->assertOk()->assertSeeInOrder($groups, false);

    $this->actingAs(User::query()->where('email', 'dan@example.test')->sole(), 'workbench');
    $this->get('/')->assertOk()
        ->assertSee('class="fi-quick-login-current" data-color="3"', false)
        ->assertSeeInOrder($groups, false);
});

it('groups by organization key even when companies have the same name', function (): void {
    Organization::query()->where('name', 'Contoso')->update(['name' => 'Northwind']);

    foreach (['/login', '/'] as $path) {
        if ($path === '/') {
            $this->actingAs(User::query()->where('email', 'eva@example.test')->sole(), 'workbench');
        }

        $document = new DOMDocument;
        $document->loadHTML($this->get($path)->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $groups = $xpath->query('//div[@class="fi-quick-login-group"]');

        expect($groups->length)->toBe(3);
        foreach ([
            ['Northwind', 'alex@example.test'],
            ['Northwind', 'eva@example.test'],
            ['Fabrikam', 'zoe@example.test'],
        ] as $index => [$name, $email]) {
            $group = $groups->item($index);
            expect($xpath->evaluate('normalize-space(./h3/text())', $group))->toBe($name)
                ->and($xpath->evaluate('string(./h3/span)', $group))->toBe('3')
                ->and($xpath->evaluate('count(.//button[@name="selection"])', $group))->toBe(3.0)
                ->and($group->textContent)->toContain($email);
        }
    }
});

it('rejects stale organization membership without changing the session', function (bool $switcher, string $change): void {
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $zoe = User::query()->where('email', 'zoe@example.test')->sole();
    if ($switcher) {
        $this->actingAs($alex, 'workbench');
    }

    $path = $switcher ? '/' : '/login';
    $selection = accountSelection($this->get($path)->assertOk(), $zoe->email);
    expect($selection)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();

    $northwind = $alex->currentOrganization()->getKey();
    match ($change) {
        'transferred' => $zoe->organizations()->sync([$northwind]),
        'removed' => $zoe->organizations()->detach(),
        'ambiguous' => $zoe->organizations()->attach($northwind),
    };

    expect($zoe->fresh()->getRawOriginal())->toBe($zoe->getRawOriginal());
    $this->withCookie(config('session.cookie'), $sessionId)
        ->post('/quick-login', ['_token' => $token, 'selection' => $selection])
        ->assertForbidden();

    if ($switcher) {
        $this->assertAuthenticatedAs($alex, 'workbench');
    } else {
        $this->assertGuest('workbench');
    }
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);

    $page = $this->get($path)->assertOk();
    if ($change === 'transferred') {
        expect(accountSelection($page, $zoe->email))->not->toBeEmpty();
    } else {
        $page->assertSeeText('This account needs a single organization.');
        expect(accountSelection($page, $zoe->email))->toBeEmpty();
    }
})->with(['first login' => false, 'header' => true])->with(['transferred', 'removed', 'ambiguous']);

it('requires a new password confirmation after changing the local test account', function (): void {
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $anna = User::query()->where('email', 'anna@example.test')->sole();
    $this->actingAs($alex, 'workbench');
    $selection = accountSelection($this->get('/')->assertOk(), $anna->email);
    $this->withCookie(config('session.cookie'), session()->getId())
        ->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post('/quick-login', ['_token' => session()->token(), 'selection' => $selection])
        ->assertStatus(303);
    $this->assertAuthenticatedAs($anna, 'workbench');
    expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
});

it('preserves password confirmation if a switch is refused', function (): void {
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $this->actingAs($alex, 'workbench');
    $selection = accountSelection($this->get('/')->assertOk(), 'anna@example.test');
    $confirmedAt = now()->timestamp;
    workbenchPlugin()->users([$alex->email]);
    $this->withCookie(config('session.cookie'), session()->getId())
        ->withSession(['auth.password_confirmed_at' => $confirmedAt])
        ->post('/quick-login', ['_token' => session()->token(), 'selection' => $selection])
        ->assertForbidden()->assertSessionHas('auth.password_confirmed_at', $confirmedAt);
    $this->assertAuthenticatedAs($alex, 'workbench');
});
