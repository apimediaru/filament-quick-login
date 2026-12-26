<?php

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\UserWithArrayTenants;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\UserWithoutEmail;
use ApiMedia\FilamentQuickLogin\Workbench\DemoUsersSeeder;
use ApiMedia\FilamentQuickLogin\Workbench\Organization;
use ApiMedia\FilamentQuickLogin\Workbench\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\View\ViewException;

beforeEach(function (): void {
    localWorkbench();
    $this->seed(DemoUsersSeeder::class);
});

function nativePlugin(): QuickLoginPlugin
{
    return Filament::getPanel('native')->getPlugin('quick-login');
}

function ivan(): User
{
    return User::query()->where('username', 'ivan')->sole();
}

it('selects both same-named companies by exact identifier and preserves the active pair', function (bool $array): void {
    if ($array) {
        config(['auth.providers.workbench.model' => UserWithArrayTenants::class]);
    }
    $ivan = $array ? UserWithArrayTenants::query()->where('username', 'ivan')->sole() : ivan();
    $memberships = DB::table('workbench_memberships')->get()->toArray();
    $page = $this->get('/native/login')->assertOk()->assertSeeText(['Meridian (north-hub)', 'Meridian (south-hub)']);
    $north = accountSelection($page, 'ivan', 'Meridian (north-hub)');
    $south = accountSelection($page, 'ivan', 'Meridian (south-hub)');
    expect($north)->not->toBeEmpty()->not->toBe($south)
        ->and($south)->not->toBeEmpty()
        ->and(quickLoginRoleList($page, 'Ivan Petrov · Meridian (north-hub)'))->toBe([
            'Manager', 'Reviewer', 'Coordinator', 'Analyst', 'Dispatcher', 'Supervisor', 'Operator', 'Auditor', 'Editor', 'Observer',
        ])
        ->and(quickLoginRoleList($page, 'Ivan Petrov · Meridian (south-hub)'))->toHaveCount(2)
        ->and(quickLoginRoleList($page, 'Anna Chen · Northwind'))->toBe([])
        ->and(Filament::getTenant())->toBeNull();

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/native/quick-login', ['_token' => session()->token(), 'selection' => $south])
        ->assertStatus(303)->assertRedirect('/native/south-hub');
    $this->assertAuthenticatedAs($ivan, 'workbench');

    $this->withCookie(config('session.cookie'), session()->getId());
    $header = $this->get('/native/south-hub?filters[status]=closed')->assertOk()
        ->assertSeeText('Meridian (south-hub)');
    $active = quickLoginXPath($header)->query('//li[@aria-current="true" and not(.//button[@name="selection"])]');
    expect($active->length)->toBe(1)
        ->and($active->item(0)->getAttribute('data-identifier'))->toBe('ivan')
        ->and(trim($active->item(0)->parentNode->parentNode->getElementsByTagName('h3')->item(0)->firstChild->textContent))->toBe('Meridian (south-hub)')
        ->and(accountSelection($header, 'ivan', 'Meridian (south-hub)'))->toBeEmpty()
        ->and(Filament::getTenant()->slug)->toBe('south-hub');

    $this->post('/native/quick-login', [
        '_token' => session()->token(),
        'selection' => accountSelection($header, 'ivan', 'Meridian (north-hub)'),
        'query' => 'filters[status]=closed',
    ])->assertStatus(303)->assertRedirect('/native/north-hub');
    $this->assertAuthenticatedAs($ivan, 'workbench');
    expect(DB::table('workbench_memberships')->get()->toArray())->toEqual($memberships);

    $this->withCookie(config('session.cookie'), session()->getId());
    $header = $this->get('/native/north-hub')->assertOk();
    $active = quickLoginXPath($header)->query('//li[@aria-current="true" and not(.//button[@name="selection"])]');
    expect($active->length)->toBe(1)
        ->and($active->item(0)->getAttribute('data-identifier'))->toBe('ivan')
        ->and(trim($active->item(0)->parentNode->parentNode->getElementsByTagName('h3')->item(0)->firstChild->textContent))->toBe('Meridian (north-hub)')
        ->and(accountSelection($header, 'ivan', 'Meridian (north-hub)'))->toBeEmpty();
})->with(['collection' => false, 'array with duplicate memberships' => true]);

it('uses a global one-argument role callback for both companies and distinguishes their headings', function (): void {
    nativePlugin()->roles(fn (User $user): array => $user->username === 'ivan' ? ['Same role'] : []);
    $page = $this->get('/native/login')->assertOk();
    foreach (['Meridian (north-hub)', 'Meridian (south-hub)'] as $company) {
        expect(accountSelection($page, 'ivan', $company))->not->toBeEmpty()
            ->and(quickLoginRoleList($page, 'Ivan Petrov · '.$company))->toBe(['Same role']);
    }

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/native/quick-login', [
            '_token' => session()->token(),
            'selection' => accountSelection($page, 'ivan', 'Meridian (north-hub)'),
        ])->assertRedirect('/native/north-hub');
    $this->assertAuthenticatedAs(ivan(), 'workbench');

    $this->withCookie(config('session.cookie'), session()->getId());
    $header = $this->get('/native/north-hub')->assertOk();
    $this->post('/native/quick-login', [
        '_token' => session()->token(),
        'selection' => accountSelection($header, 'ivan', 'Meridian (south-hub)'),
    ])->assertRedirect('/native/south-hub');
    $this->assertAuthenticatedAs(ivan(), 'workbench');
});

it('preserves a native Filament panel without opt-in and a service panel without tenancy', function (): void {
    $ivan = ivan();
    $page = $this->get('/native-default/login')->assertOk()->assertDontSee('fi-quick-login-organization"', false);
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/native-default/quick-login', ['_token' => session()->token(), 'selection' => accountSelection($page, $ivan->email)])
        ->assertRedirect('/native-default/north-hub');
    $this->withCookie(config('session.cookie'), session()->getId());
    $page = $this->get('/native-default/north-hub')->assertOk()->assertDontSee('fi-quick-login-organization"', false);
    expect(accountSelection($page, $ivan->email))->toBeEmpty();

    $ivan->organizations()->detach();
    $this->get('/other')->assertOk()->assertSeeText('Ivan Petrov')->assertDontSee('fi-quick-login-organization"', false);
});

it('selects an organization on a native panel without configuring role labels', function (): void {
    Filament::getPanel('native-default')->getPlugin('quick-login')->tenants();
    $page = $this->get('/native-default/login')->assertOk()->assertDontSee('class="fi-quick-login-role-details"', false);
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/native-default/quick-login', [
            '_token' => session()->token(),
            'selection' => accountSelection($page, 'ivan@example.test', 'Meridian (south-hub)'),
        ])->assertRedirect('/native-default/south-hub');
    $this->assertAuthenticatedAs(ivan(), 'workbench');
});

it('rejects combining legacy and native tenant configuration in either order', function (bool $nativeFirst): void {
    $plugin = QuickLoginPlugin::make();
    $tenant = fn (User $user) => $user->currentOrganization();
    expect(fn () => $nativeFirst ? $plugin->tenants()->tenant($tenant) : $plugin->tenant($tenant)->tenants())
        ->toThrow(LogicException::class, 'tenant() and tenants() cannot be used together');
})->with([true, false]);

it('requires a Filament tenant configuration', function (): void {
    Filament::getPanel('other')->getPlugin('quick-login')->tenants();
    $this->withoutExceptionHandling()->get('/other/login');
})->throws(ViewException::class, 'requires a panel with native Filament tenancy');

it('requires HasTenants even when no configured user has been found yet', function (): void {
    config(['auth.providers.workbench.model' => UserWithoutEmail::class]);
    $this->withoutExceptionHandling()->get('/native/login');
})->throws(ViewException::class, 'requires the user model to implement Filament HasTenants');

it('renders a disabled row at zero eligible tenants without calling the required tenant role callback', function (): void {
    $ivan = ivan();
    $ivan->organizations()->updateExistingPivot($ivan->getTenants(Filament::getPanel('native'))->modelKeys()[0], ['listed' => false]);
    $ivan->organizations()->updateExistingPivot($ivan->getTenants(Filament::getPanel('native'))->sole()->getKey(), ['allowed' => false]);
    nativePlugin()->users(['ivan'], column: 'username')->roles(fn (User $user, Organization $company) => throw new RuntimeException('Unexpected callback'));

    $login = $this->get('/native/login')->assertOk()->assertSeeText('No available organizations');
    expect(accountSelection($login, 'ivan'))->toBeEmpty();
    $alex = User::query()->where('username', 'alex')->sole();
    $this->actingAs($alex, 'workbench');
    nativePlugin()->roles(function (User $user, Organization $company): array {
        expect($user->username)->toBe('alex')->and($company->slug)->toBe('northwind');

        return [];
    });
    $page = $this->get('/native/northwind')->assertOk()->assertSeeText('No available organizations');
    expect(accountSelection($page, 'ivan'))->toBeEmpty();
});

it('checks membership and access separately again before switching and leaves the session intact', function (string $change): void {
    $ivan = ivan();
    $alex = User::query()->where('username', 'alex')->sole();
    $company = Organization::query()->where('slug', 'south-hub')->sole();
    $this->actingAs($alex, 'workbench');
    $page = $this->get('/native/northwind')->assertOk();
    $choice = accountSelection($page, 'ivan', 'Meridian (south-hub)');
    expect($choice)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();

    if ($change === 'panel') {
        $ivan->update(['can_access_panel' => false]);
    } else {
        $ivan->organizations()->updateExistingPivot($company->getKey(), [$change => false]);
        expect($ivan->canAccessTenant($company))->toBe($change === 'listed')
            ->and($ivan->getTenants(Filament::getPanel('native'))->contains($company))->toBe($change === 'allowed');
    }

    $this->withCookie(config('session.cookie'), $sessionId)
        ->post('/native/quick-login', ['_token' => $token, 'selection' => $choice])
        ->assertForbidden();
    $this->assertAuthenticatedAs($alex, 'workbench');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);

    $page = $this->get('/native/northwind')->assertOk();
    if ($change === 'panel') {
        $page->assertSeeText('No access to this panel');
        expect(accountSelection($page, 'ivan'))->toBeEmpty();
    } else {
        expect(accountSelection($page, 'ivan', 'Meridian (north-hub)'))->not->toBeEmpty()
            ->and(accountSelection($page, 'ivan', 'Meridian (south-hub)'))->toBeEmpty();
    }
})->with(['listed', 'allowed', 'panel']);

it('keeps the selected company valid when a different membership is added', function (): void {
    $selection = accountSelection($this->get('/native/login')->assertOk(), 'ivan', 'Meridian (south-hub)');
    $ivan = ivan();
    $ivan->organizations()->attach(Organization::query()->where('slug', 'northwind')->sole());

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/native/quick-login', ['_token' => session()->token(), 'selection' => $selection])
        ->assertRedirect('/native/south-hub');
    $this->assertAuthenticatedAs($ivan, 'workbench');
});

it('rejects a selection issued in a different mode even with the same column and identifier', function (): void {
    $panel = Filament::getPanel('native-default');
    $choice = accountSelection($this->get('/native-default/login')->assertOk(), 'ivan@example.test');
    expect($choice)->not->toBeEmpty();
    $panel->getPlugin('quick-login')->tenants();

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/native-default/quick-login', ['_token' => session()->token(), 'selection' => $choice])
        ->assertForbidden();
    $this->assertGuest('workbench');
});
