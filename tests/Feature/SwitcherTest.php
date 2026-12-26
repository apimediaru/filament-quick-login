<?php

use ApiMedia\FilamentQuickLogin\Workbench\DemoUsersSeeder;
use ApiMedia\FilamentQuickLogin\Workbench\User;

beforeEach(function (): void {
    $this->seed(DemoUsersSeeder::class);
    localWorkbench();
});

it('keeps account details inside the switcher and only the icon on its trigger', function (string $name, array $roles, array $details): void {
    $account = User::query()->where('email', 'alex@example.test')->sole();
    $account->update(['name' => $name]);
    workbenchPlugin()->users([$account->email])->roles(fn () => $roles);

    $page = $this->actingAs($account, 'workbench')->get('/')->assertOk();
    $xpath = quickLoginXPath($page);
    $trigger = '//button[@class="fi-quick-login-current"]';
    $current = '//li[@aria-current="true"]';

    expect($xpath->evaluate("normalize-space($trigger)"))->toBe('')
        ->and($xpath->evaluate("string($trigger/@aria-label)"))->toBe('Switch account')
        ->and($xpath->query("$trigger//*[local-name()='svg']")->length)->toBe(1)
        ->and($xpath->query('//*[@class="fi-quick-login-control"]/*[@class="fi-quick-login-role-details"]')->length)->toBe(0);
    $labels = $xpath->query("$current//strong[not(@aria-hidden)] | $current/span[@class='fi-quick-login-identifier'] | $current//button/span");
    expect(array_map(fn (DOMNode $node) => trim($node->textContent), iterator_to_array($labels)))->toBe($details);
})->with([
    'name and role' => ['Alex Rivera', ['Administrator'], ['Alex Rivera', 'alex@example.test', 'Administrator']],
    'multiple roles' => ['Alex Rivera', ['Administrator', 'Reviewer', 'Coordinator'], ['Alex Rivera', 'alex@example.test', 'Administrator', '+2']],
    'name and identifier' => ['Alex Rivera', [], ['Alex Rivera', 'alex@example.test']],
    'identifier and role' => ['', ['Administrator'], ['alex@example.test', 'Administrator']],
    'identifier only' => ['', [], ['alex@example.test']],
    'identical name and identifier' => ['alex@example.test', [], ['alex@example.test']],
]);

it('keeps the plain switcher informative when it has no alternatives', function (): void {
    $account = User::query()->where('email', 'zoe@example.test')->sole();
    $page = $this->actingAs($account, 'workbench')->get('/plain')->assertOk();
    $xpath = quickLoginXPath($page);
    $panel = '//*[@class="fi-quick-login-panel"]';
    expect($xpath->query("$panel//li[@aria-current='true' and @data-identifier='zoe@example.test']")->length)->toBe(1)
        ->and($xpath->query("$panel//button")->length)->toBe(0)
        ->and($xpath->query("$panel//p[normalize-space(.)='No other available accounts']")->length)->toBe(1)
        ->and($xpath->query("$panel//details[@open]//small[normalize-space(.)='Account not found']")->length)->toBe(1)
        ->and($xpath->query("$panel//kbd")->length)->toBe(1);
});

it('describes an empty legacy organization result the same way for zero and multiple memberships', function (): void {
    $alex = User::query()->where('email', 'alex@example.test')->sole();
    $anna = User::query()->where('email', 'anna@example.test')->sole();
    $ivan = User::query()->where('username', 'ivan')->sole();
    $anna->organizations()->detach();
    workbenchPlugin()->users([$alex->email, $anna->email, $ivan->email]);

    $xpath = quickLoginXPath($this->actingAs($alex, 'workbench')->get('/')->assertOk());
    foreach ([$anna, $ivan] as $account) {
        $row = "//li[@data-identifier='{$account->email}']";
        expect($xpath->query("$row//small[normalize-space(.)='No organization is available for this account']")->length)->toBe(1)
            ->and($xpath->query("$row//button[@name='selection']")->length)->toBe(0);
    }
});

it('distinguishes accounts with identical names and roles by identifier', function (): void {
    $current = User::query()->where('email', 'alex@example.test')->sole();
    workbenchPlugin()->roles(fn () => ['Operator']);
    User::query()->whereIn('email', ['anna@example.test', 'dan@example.test'])->update(['name' => 'Employee']);

    $page = $this->actingAs($current, 'workbench')->get('/')->assertOk();
    expect(accountSelection($page, 'anna@example.test', 'Northwind'))->not->toBeEmpty()
        ->not->toBe(accountSelection($page, 'dan@example.test', 'Northwind'));
    $xpath = quickLoginXPath($page);
    foreach (['anna@example.test', 'dan@example.test'] as $identifier) {
        $row = "//li[@data-identifier='$identifier']";
        $description = explode(' ', $xpath->evaluate("string($row/button[@name='selection']/@aria-describedby)"));
        expect($xpath->evaluate("normalize-space(//*[@id='{$description[0]}'])"))->toBe($identifier);
    }
});

it('keeps the native profile menu when the plugin is inactive', function (): void {
    $account = User::query()->where('email', 'alex@example.test')->sole();
    $this->actingAs($account, 'workbench');
    $this->get('/')->assertOk()->assertSee('fi-user-menu-trigger', false)->assertSee('fi-quick-login-current', false);
    config(['app.env' => 'production']);
    $this->get('/')->assertOk()->assertSee('fi-user-menu-trigger', false)->assertDontSee('fi-quick-login-current', false);
});
