<?php

namespace ApiMedia\FilamentQuickLogin\Tests;

use ApiMedia\FilamentQuickLogin\Tests\Fixtures\NativeDefaultPanelProvider;
use ApiMedia\FilamentQuickLogin\Tests\Fixtures\OtherPanelProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as OrchestraTestCase;

abstract class TestCase extends OrchestraTestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), OtherPanelProvider::class, NativeDefaultPanelProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('hashing.bcrypt.rounds', 4);
    }
}
