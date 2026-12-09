<?php

declare(strict_types=1);

use Darvis\LivewireInjectionStopper\Events\RequestBlocked;
use Darvis\LivewireInjectionStopper\LivewireInjectionStopperManager;
use Darvis\LivewireInjectionStopper\LivewireInjectionStopperServiceProvider;
use Darvis\LivewireInjectionStopper\Middleware\BlockInjectionAttempts;
use Darvis\LivewireInjectionStopper\Models\InjectionLog;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;

// Testbench runs these on its own in-memory SQLite connection, never on an app database.
uses(RefreshDatabase::class);

beforeEach(function () {
    Route::middleware(BlockInjectionAttempts::class)->get('/test', fn () => 'ok');
});

function scheduledPrune(): ?ScheduledEvent
{
    foreach (app(Schedule::class)->events() as $event) {
        if (str_contains((string) $event->command, 'model:prune') && str_contains((string) $event->command, 'InjectionLog')) {
            return $event;
        }
    }

    return null;
}

it('ships the migration that creates the injection_log table', function () {
    expect(Schema::hasTable('injection_log'))->toBeTrue()
        ->and(Schema::hasColumns('injection_log', ['reason', 'ip', 'user_agent', 'method', 'url', 'exception', 'message', 'created_at']))->toBeTrue();
});

it('writes nothing to the database by default', function () {
    $this->get('/test', ['User-Agent' => 'python-requests/2.28.0'])->assertForbidden();

    expect(InjectionLog::query()->count())->toBe(0);
});

it('writes every blocked request to the injection log once enabled', function () {
    config(['livewire-injection-stopper.database_log.enabled' => true]);

    $this->get('/test?page=2', ['User-Agent' => 'python-requests/2.28.0'])->assertForbidden();

    $entry = InjectionLog::query()->sole();

    expect($entry->reason)->toBe(RequestBlocked::BLOCKED_USER_AGENT)
        ->and($entry->ip)->toBe('127.0.0.1')
        ->and($entry->user_agent)->toBe('python-requests/2.28.0')
        ->and($entry->method)->toBe('GET')
        ->and($entry->url)->toBe('http://localhost/test?page=2')
        ->and($entry->exception)->toBeNull()
        ->and($entry->created_at)->not->toBeNull();
});

it('stores the class and message of a silenced exception', function () {
    config(['livewire-injection-stopper.database_log.enabled' => true]);

    app(LivewireInjectionStopperManager::class)->reject(
        Request::create('/livewire/update', 'POST'),
        RequestBlocked::LOCKED_PROPERTY,
        new CannotUpdateLockedPropertyException('isAdmin'),
    );

    $entry = InjectionLog::query()->sole();

    expect($entry->reason)->toBe(RequestBlocked::LOCKED_PROPERTY)
        ->and($entry->exception)->toBe(CannotUpdateLockedPropertyException::class)
        ->and($entry->message)->toContain('isAdmin');
});

it('cuts a very long user agent and url to 2000 characters', function () {
    config(['livewire-injection-stopper.database_log.enabled' => true]);

    $this->get('/test?q='.str_repeat('a', 3000), ['User-Agent' => 'python'.str_repeat('x', 3000)])->assertForbidden();

    $entry = InjectionLog::query()->sole();

    expect(strlen((string) $entry->user_agent))->toBe(2000)
        ->and(strlen($entry->url))->toBe(2000);
});

it('still blocks the request when the table is missing', function () {
    config(['livewire-injection-stopper.database_log.enabled' => true]);
    Schema::drop('injection_log');

    $this->get('/test', ['User-Agent' => 'python-requests/2.28.0'])->assertForbidden()->assertSee('Access Denied');
});

it('prunes entries older than the retention', function () {
    config(['livewire-injection-stopper.database_log.retention_days' => 30]);

    $old = InjectionLog::query()->create(['reason' => 'blocked_ip', 'method' => 'GET', 'url' => 'http://localhost/old']);
    $old->forceFill(['created_at' => now()->subDays(31)])->save();
    InjectionLog::query()->create(['reason' => 'blocked_ip', 'method' => 'GET', 'url' => 'http://localhost/new']);

    $this->artisan('model:prune', ['--model' => [InjectionLog::class]])->assertSuccessful();

    expect(InjectionLog::query()->pluck('url')->all())->toBe(['http://localhost/new']);
});

it('schedules the pruning only while the database log is enabled', function () {
    expect(scheduledPrune())->toBeNull();

    config(['livewire-injection-stopper.database_log.enabled' => true]);
    (new LivewireInjectionStopperServiceProvider(app()))->boot();

    expect(scheduledPrune()?->expression)->toBe('0 0 * * *');
});

it('publishes the migrations under their own tag', function () {
    $paths = LivewireInjectionStopperServiceProvider::pathsToPublish(
        LivewireInjectionStopperServiceProvider::class,
        'livewire-injection-stopper-migrations'
    );

    expect(array_key_first($paths))->toEndWith('database/migrations')
        ->and(reset($paths))->toBe(database_path('migrations'));
});
