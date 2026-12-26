<?php

use ApiMedia\FilamentQuickLogin\QuickLoginPlugin;
use ApiMedia\FilamentQuickLogin\Tests\TestCase;
use Filament\Facades\Filament;
use Illuminate\Testing\TestResponse;

pest()->extend(TestCase::class)->in('Feature');

function localWorkbench(): void
{
    app()->instance('env', 'local');
    config(['app.env' => 'local']);
}

function workbenchPlugin(): QuickLoginPlugin
{
    return Filament::getPanel('workbench')->getPlugin('quick-login');
}

function quickLoginXPath(TestResponse $page): DOMXPath
{
    $document = new DOMDocument;
    $document->loadHTML('<?xml encoding="UTF-8">'.$page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

    return new DOMXPath($document);
}

function accountSelection(TestResponse $page, string $identifier = 'alex@example.test', ?string $company = null): string
{
    $xpath = quickLoginXPath($page);
    $scope = $company === null ? '' : "//div[h3[normalize-space(text())='$company']]";
    $buttons = $xpath->query("$scope//li[@data-identifier='$identifier']/button[@name='selection']");
    expect($buttons->length)->toBeLessThanOrEqual(1);

    return $buttons->item(0)?->getAttribute('value') ?? '';
}

function quickLoginRoleList(TestResponse $page, string $account): array
{
    $list = "//ul[@class='fi-quick-login-role-list' and @aria-label='Roles for $account']";
    $labels = quickLoginXPath($page)->query("$list/li[not(button)] | $list/li/button/span[@class='fi-quick-login-roles']");

    return array_map(fn (DOMNode $item): string => trim($item->textContent), iterator_to_array($labels));
}
