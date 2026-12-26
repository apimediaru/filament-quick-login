<?php

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\UserWithoutEmail;
use ApiMedia\FilamentQuickLogin\Workbench\DemoUsersSeeder;
use ApiMedia\FilamentQuickLogin\Workbench\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\ViewException;

beforeEach(function (): void {
    localWorkbench();
    $this->seed(DemoUsersSeeder::class);
});

it('selects exact distinct account IDs and removes repeated configured values', function (): void {
    $panel = Filament::getPanel('other');
    $panel->getPlugin('quick-login')->users(emails: ['1', '10', '1'], column: 'id');
    $page = $this->get('/other/login')->assertOk();
    $first = accountSelection($page, '1');
    $tenth = accountSelection($page, '10');
    expect($first)->not->toBeEmpty()->not->toBe($tenth)
        ->and($tenth)->not->toBeEmpty();

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/other/quick-login', ['_token' => session()->token(), 'selection' => $first])
        ->assertRedirect('/other');
    $this->assertAuthenticatedAs(User::query()->findOrFail(1), 'workbench');

    $this->withCookie(config('session.cookie'), session()->getId());
    $header = $this->get('/other')->assertOk();
    $this->post('/other/quick-login', ['_token' => session()->token(), 'selection' => accountSelection($header, '10')])
        ->assertRedirect('/other');
    $this->assertAuthenticatedAs(User::query()->findOrFail(10), 'workbench');
});

it('logs in and switches with only the configured identifier and a HasName model', function (string $column, array $identifiers): void {
    Schema::create('users_without_email', function (Blueprint $table): void {
        $table->id();
        $table->string('username');
        $table->string('phone');
        $table->string('first_name');
        $table->string('last_name');
    });
    DB::table('users_without_email')->insert([
        ['username' => 'user-a', 'phone' => '+007123', 'first_name' => 'Anna', 'last_name' => 'North'],
        ['username' => 'user-b', 'phone' => '000007', 'first_name' => 'Boris', 'last_name' => 'South'],
    ]);
    config(['auth.providers.workbench.model' => UserWithoutEmail::class]);
    Filament::getPanel('other')->getPlugin('quick-login')->users(fn () => $identifiers, column: $column);

    $page = $this->get('/other/login')->assertOk()->assertSeeText('Anna North');
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/other/quick-login', ['_token' => session()->token(), 'selection' => accountSelection($page, $identifiers[0])])
        ->assertRedirect('/other');
    $this->assertAuthenticatedAs(UserWithoutEmail::query()->findOrFail(1), 'workbench');

    $this->withCookie(config('session.cookie'), session()->getId());
    $header = $this->get('/other')->assertOk()->assertSeeText('Boris South');
    expect(quickLoginXPath($header)->evaluate('string(//li[@aria-current="true"]/span[@class="fi-quick-login-identifier"])'))->toBe($identifiers[0]);
    $this->post('/other/quick-login', ['_token' => session()->token(), 'selection' => accountSelection($header, $identifiers[1])])
        ->assertRedirect('/other');
    $this->assertAuthenticatedAs(UserWithoutEmail::query()->findOrFail(2), 'workbench');
})->with([
    'username' => ['username', ['user-a', 'user-b']],
    'phone preserving plus and zeros' => ['phone', ['+007123', '000007']],
]);

it('displays the identifier once when it is also the display name', function (): void {
    User::query()->where('username', 'alex')->update(['name' => 'alex']);
    workbenchPlugin()->users(['alex'], column: 'username');
    $page = $this->get('/login')->assertOk();
    $xpath = quickLoginXPath($page);
    expect($xpath->query('//li[@data-identifier="alex"]/span[@class="fi-quick-login-identifier"]')->length)->toBe(0)
        ->and($xpath->evaluate('normalize-space(//li[@data-identifier="alex"]/button[@name="selection"])'))->toBe('alex');
});

it('rejects expression and relationship columns', function (string $column): void {
    expect(fn () => QuickLoginPlugin::make()->users(['alex'], column: $column))
        ->toThrow(InvalidArgumentException::class, 'requires a single column name');
})->with(['company.username', 'lower(email)', 'email DESC', '']);

it('reports a missing configured column explicitly', function (): void {
    workbenchPlugin()->users(['alex'], column: 'unknown_column');
    $this->withoutExceptionHandling()->get('/login');
})->throws(ViewException::class, 'column [unknown_column] does not exist');

it('honors provider query constraints at rendering and submission', function (): void {
    $provider = Auth::guard('workbench')->getProvider();
    $plugin = Filament::getPanel('other')->getPlugin('quick-login');
    $plugin->users(['alex', 'anna'], column: 'username');
    $provider->withQuery(fn ($query) => $query->where('username', 'alex'));

    $page = $this->get('/other/login')->assertOk();
    $choice = accountSelection($page, 'alex');
    expect($choice)->not->toBeEmpty()->and(accountSelection($page, 'anna'))->toBeEmpty();

    $provider->withQuery(fn ($query) => $query->where('username', 'anna'));
    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/other/quick-login', ['_token' => session()->token(), 'selection' => $choice])
        ->assertForbidden();
    $this->assertGuest('workbench');
});

it('intersects the configured identifier with alternative provider filters', function (): void {
    Filament::getPanel('other')->getPlugin('quick-login')
        ->users(['anna', 'dan', 'missing'], column: 'username');
    Auth::guard('workbench')->getProvider()->withQuery(fn ($query) => $query
        ->join('workbench_users as eligible', 'eligible.id', '=', 'workbench_users.id')
        ->select('workbench_users.*')
        ->where('eligible.username', 'alex')
        ->orWhere('eligible.username', 'anna'));

    $page = $this->get('/other/login')->assertOk()
        ->assertSeeText('Anna Chen')
        ->assertDontSeeText(['Alex Rivera', 'Dan Kim']);
    $selection = accountSelection($page, 'anna');
    expect($selection)->not->toBeEmpty()
        ->and(accountSelection($page, 'missing'))->toBeEmpty()
        ->and(accountSelection($page, 'dan'))->toBeEmpty();

    $this->withCookie(config('session.cookie'), session()->getId())
        ->post('/other/quick-login', ['_token' => session()->token(), 'selection' => $selection])
        ->assertRedirect('/other');
    $this->assertAuthenticatedAs(User::query()->where('username', 'anna')->sole(), 'workbench');
});

it('rechecks alternative provider filters before switching the current account', function (): void {
    Filament::getPanel('other')->getPlugin('quick-login')->users(['anna'], column: 'username');
    $alex = User::query()->where('username', 'alex')->sole();
    $this->actingAs($alex, 'workbench');
    $provider = Auth::guard('workbench')->getProvider();
    $provider->withQuery(fn ($query) => $query->where('username', 'alex')->orWhere('username', 'anna'));

    $selection = accountSelection($this->get('/other')->assertOk(), 'anna');
    expect($selection)->not->toBeEmpty();
    $sessionId = session()->getId();
    $token = session()->token();

    $provider->withQuery(fn ($query) => $query->where('username', 'alex')->orWhere('username', 'dan'));
    $this->withCookie(config('session.cookie'), $sessionId)
        ->post('/other/quick-login', ['_token' => $token, 'selection' => $selection])
        ->assertForbidden();
    $this->assertAuthenticatedAs($alex, 'workbench');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);
});

it('keeps the identifier mandatory when a model scope clears other scopes', function (): void {
    Filament::getPanel('other')->getPlugin('quick-login')->users(['alex', 'missing'], column: 'username');
    $scopes = User::getAllGlobalScopes();
    User::addGlobalScope('workbench-eligible-user', fn (Builder $query) => $query
        ->withoutGlobalScopes()
        ->where('username', 'alex'));

    try {
        $page = $this->get('/other/login')->assertOk();
        expect(accountSelection($page, 'alex'))->not->toBeEmpty()
            ->and(accountSelection($page, 'missing'))->toBeEmpty();
    } finally {
        User::setAllGlobalScopes($scopes);
    }
});

it('refuses stale identifiers and columns without modifying the current session', function (string $change): void {
    $alex = User::query()->where('username', 'alex')->sole();
    $anna = User::query()->where('username', 'anna')->sole();
    $alex->update(['email' => 'alex']);
    $plugin = Filament::getPanel('other')->getPlugin('quick-login');
    $values = ['alex'];
    $plugin->users(function () use (&$values): array {
        return $values;
    }, column: 'username');

    $this->actingAs($anna, 'workbench');
    $selection = accountSelection($this->get('/other')->assertOk(), 'alex');
    expect($selection)->not->toBeEmpty();
    $token = session()->token();
    $sessionId = session()->getId();

    switch ($change) {
        case 'removed':
            $values = [];
            break;
        case 'different column with same value and record':
            $plugin->users(['alex'], column: 'email');
            break;
        case 'reassigned':
            $alex->update(['username' => 'alex-renamed']);
            $anna->update(['username' => 'alex']);
            break;
        case 'duplicate':
            $anna->update(['username' => 'alex']);
            break;
    }

    $this->withCookie(config('session.cookie'), $sessionId)
        ->post('/other/quick-login', ['_token' => $token, 'selection' => $selection])
        ->assertForbidden();
    $this->assertAuthenticatedAs($anna, 'workbench');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);
})->with(['removed', 'different column with same value and record', 'reassigned', 'duplicate']);

it('localizes a duplicate username, arrow hint and password tab', function (string $locale, array $strings): void {
    app()->setLocale($locale);
    Filament::getPanel('other')->getPlugin('quick-login')->users(['alex', 'anna'], column: 'username');
    User::query()->where('username', 'ivan')->update(['username' => 'alex']);
    $page = $this->get('/other/login')->assertOk()->assertSeeText($strings);
    expect(accountSelection($page, 'alex'))->toBeEmpty()->and(accountSelection($page, 'anna'))->not->toBeEmpty();
})->with([
    'Russian' => ['ru', ['Идентификатор совпадает', 'В пустом поле имени пользователя', 'По паролю']],
    'English' => ['en', ['More than one account matches this identifier', 'In the empty sign-in field', 'Password']],
]);

it('binds a selection to its issuing guard and ignores request-supplied lookup fields', function (): void {
    $panel = Filament::getPanel('other');
    $alex = User::query()->where('username', 'alex')->sole();
    $anna = User::query()->where('username', 'anna')->sole();
    $panel->getPlugin('quick-login')->users(['alex', 'anna'], column: 'username');
    $this->actingAs($anna, 'workbench');
    $selection = accountSelection($this->get('/other')->assertOk(), 'alex');
    $token = session()->token();
    $sessionId = session()->getId();
    config(['auth.guards.alternate' => ['driver' => 'session', 'provider' => 'workbench']]);

    $panel->authGuard('alternate');
    $this->withCookie(config('session.cookie'), $sessionId)
        ->post('/other/quick-login', ['_token' => $token, 'selection' => $selection])
        ->assertForbidden();
    $this->assertAuthenticatedAs($anna, 'workbench');
    $this->assertGuest('alternate');
    expect(session()->getId())->toBe($sessionId)->and(session()->token())->toBe($token);

    $panel->authGuard('workbench');
    $this->post('/other/quick-login', [
        '_token' => $token, 'selection' => $selection, 'column' => 'email', 'identifier' => $anna->email,
    ])->assertRedirect('/other');
    $this->assertAuthenticatedAs($alex, 'workbench');
});
