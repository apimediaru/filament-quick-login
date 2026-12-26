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
    $buttons = $xpath->query("$scope//button[@name='selection'][.//span[@class='fi-quick-login-identifier' and normalize-space(.)='$identifier'] or parent::li[@data-identifier='$identifier']]");
    expect($buttons->length)->toBeLessThanOrEqual(1);

    return $buttons->item(0)?->getAttribute('value') ?? '';
}

function quickLoginRoleList(TestResponse $page, string $account): array
{
    $labels = quickLoginXPath($page)->query("//ul[@class='fi-quick-login-role-list' and @aria-label='Roles for $account']/li");

    return array_map(fn (DOMNode $item): string => trim($item->textContent), iterator_to_array($labels));
}
