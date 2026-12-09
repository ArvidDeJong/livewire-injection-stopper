<?php

declare(strict_types=1);

namespace Darvis\LivewireInjectionStopper\Tests;

use Darvis\LivewireInjectionStopper\LivewireInjectionStopperServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /**
     * @param  Application  $app
     * @return array<int, class-string<ServiceProvider>>
     */
    protected function getPackageProviders($app): array
    {
        // Testbench does no package discovery, and laravel/mcp is optional.
        $mcp = 'Laravel\\Mcp\\Server\\McpServiceProvider';

        return array_values(array_filter([
            LivewireServiceProvider::class,
            class_exists($mcp) ? $mcp : null,
            LivewireInjectionStopperServiceProvider::class,
        ]));
    }

    /**
     * An app key for Livewire snapshots and a silent log channel. The package config keeps its defaults,
     * so the tests exercise what a host app gets.
     *
     * @param  Application  $app
     */
    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('logging.default', 'null');
    }
}
