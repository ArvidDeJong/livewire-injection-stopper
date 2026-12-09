<?php

declare(strict_types=1);

namespace Darvis\LivewireInjectionStopper;

use Darvis\LivewireInjectionStopper\Console\Commands\AuditLivewireSecurity;
use Darvis\LivewireInjectionStopper\Exceptions\SilentExceptionHandler;
use Darvis\LivewireInjectionStopper\Mcp\InjectionStopperServer;
use Darvis\LivewireInjectionStopper\Middleware\BlockInjectionAttempts;
use Darvis\LivewireInjectionStopper\Models\InjectionLog;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Facades\Mcp;
use Throwable;

final class LivewireInjectionStopperServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/livewire-injection-stopper.php', 'livewire-injection-stopper');

        $this->app->singleton(LivewireInjectionStopperManager::class);
        $this->app->alias(LivewireInjectionStopperManager::class, 'livewire-injection-stopper');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->registerPublishing();
        $this->registerCommands();
        $this->registerPruning();
        $this->registerMiddleware();
        $this->registerExceptionHandling();
        $this->registerMcpServer();
    }

    private function registerPublishing(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->publishes([
            __DIR__.'/../config/livewire-injection-stopper.php' => config_path('livewire-injection-stopper.php'),
        ], 'livewire-injection-stopper-config');

        $this->publishes([
            __DIR__.'/../database/migrations' => database_path('migrations'),
        ], 'livewire-injection-stopper-migrations');
    }

    private function registerCommands(): void
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            AuditLivewireSecurity::class,
        ]);
    }

    /**
     * Remove old injection log entries daily while the database log is enabled, so the host
     * app needs nothing but a running scheduler. The retention is read by the model's prunable().
     */
    private function registerPruning(): void
    {
        if (! $this->app->make(LivewireInjectionStopperManager::class)->logsToDatabase()) {
            return;
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('model:prune', ['--model' => [InjectionLog::class]])->daily();
        });
    }

    /**
     * laravel/mcp is optional (it needs Laravel 12.41 or newer), so the server is only registered
     * when the host app has installed it. Local means stdio through php artisan mcp:start, which
     * needs shell access on the machine whose database holds the log.
     */
    private function registerMcpServer(): void
    {
        $manager = $this->app->make(LivewireInjectionStopperManager::class);

        if (! class_exists(Mcp::class) || ! $manager->mcpEnabled()) {
            return;
        }

        Mcp::local($manager->mcpHandle(), InjectionStopperServer::class);
    }

    /**
     * The middleware runs on every web request; the alias is for other groups or single routes.
     *
     * It goes into the kernel's web group, not only the router's. Every kernel change (Sanctum's
     * prependToMiddlewarePriority() while it boots, for one) rebuilds the router's groups from
     * the kernel, and a middleware that was only pushed onto the router is gone after that.
     * Both calls skip a middleware that is already in the group, so an app that lists it in
     * bootstrap/app.php as well gets it once.
     */
    private function registerMiddleware(): void
    {
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('livewire-injection-stopper', BlockInjectionAttempts::class);

        $kernel = $this->app->bound(HttpKernelContract::class) ? $this->app->make(HttpKernelContract::class) : null;

        if ($kernel instanceof HttpKernel && array_key_exists('web', $kernel->getMiddlewareGroups())) {
            $kernel->appendMiddlewareToGroup('web', BlockInjectionAttempts::class);
        }

        $router->pushMiddlewareToGroup('web', BlockInjectionAttempts::class);
    }

    /**
     * Keep bot-driven Livewire exceptions out of error tracking. The block response itself
     * is produced by the middleware, which replaces the rendered error response; a
     * renderable() callback would lose against the exception's own render() on Livewire 4.
     *
     * dontReport() is order-independent: Handler::report() consults it before any callback,
     * including one Sentry registered earlier. The reportable() callback covers the TypeError
     * case, which has no exception class of its own; it runs before callbacks the app registers
     * in withExceptions(), because resolving() fires before afterResolving(). Both hooks are
     * looked up with method_exists() on purpose: in tests and under Octane, Collision wraps the
     * app handler in a decorator that forwards reportable() but has no dontReport().
     */
    private function registerExceptionHandling(): void
    {
        if (! $this->app->make(LivewireInjectionStopperManager::class)->silencesLockedPropertyExceptions()) {
            return;
        }

        $configure = function (object $handler): void {
            if (method_exists($handler, 'dontReport')) {
                $handler->dontReport(SilentExceptionHandler::getDontReport());
            }

            if (method_exists($handler, 'reportable')) {
                // Returning false stops the reporting of this one exception. Never add ->stop():
                // on a callback that handles every Throwable it stops the reporting of every
                // exception in the application, which is what 1.2.3 shipped.
                $handler->reportable(function (Throwable $e): ?bool {
                    return SilentExceptionHandler::shouldSilence($e) ? false : null;
                });
            }
        };

        $this->app->resolving(ExceptionHandler::class, $configure);

        if ($this->app->resolved(ExceptionHandler::class)) {
            $configure($this->app->make(ExceptionHandler::class));
        }
    }
}
