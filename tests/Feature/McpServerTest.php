<?php

declare(strict_types=1);

use Darvis\LivewireInjectionStopper\Mcp\InjectionStopperServer;
use Darvis\LivewireInjectionStopper\Mcp\Tools\ListBlockedRequests;
use Darvis\LivewireInjectionStopper\Mcp\Tools\SummarizeBlockedRequests;
use Darvis\LivewireInjectionStopper\Models\InjectionLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Registrar;

/**
 * laravel/mcp is optional and needs Laravel 12.41 or newer, so it is not a dev dependency: the
 * CI matrix also installs Laravel 11. Install it locally to run these tests.
 */
uses(RefreshDatabase::class);

beforeEach(function () {
    if (! class_exists(Server::class)) {
        $this->markTestSkipped('laravel/mcp is not installed.');
    }
});

function logEntry(string $reason, string $ip, string $userAgent, int $daysAgo = 0): InjectionLog
{
    $entry = InjectionLog::query()->create([
        'reason' => $reason,
        'ip' => $ip,
        'user_agent' => $userAgent,
        'method' => 'GET',
        'url' => 'http://localhost/'.$reason,
    ]);

    $entry->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

    return $entry;
}

it('registers the local server under the configured handle', function () {
    expect(app(Registrar::class)->getLocalServer('injection-stopper'))->not->toBeNull();
});

it('lists blocked requests newest first, filtered by reason and ip', function () {
    logEntry('blocked_user_agent', '203.0.113.1', 'python-requests/2.28.0');
    logEntry('suspicious_payload', '203.0.113.2', 'Mozilla/5.0');
    logEntry('blocked_user_agent', '203.0.113.2', 'curl/8.0');

    InjectionStopperServer::tool(ListBlockedRequests::class, ['reason' => 'blocked_user_agent'])
        ->assertOk()
        ->assertSee('curl/8.0')
        ->assertSee('python-requests/2.28.0')
        ->assertDontSee('Mozilla/5.0');

    InjectionStopperServer::tool(ListBlockedRequests::class, ['ip' => '203.0.113.1'])
        ->assertOk()
        ->assertSee('python-requests/2.28.0')
        ->assertDontSee('curl/8.0');
});

it('leaves out entries older than the days asked for', function () {
    logEntry('blocked_ip', '203.0.113.9', 'old-client', daysAgo: 10);

    InjectionStopperServer::tool(ListBlockedRequests::class)->assertOk()->assertDontSee('old-client');
    InjectionStopperServer::tool(ListBlockedRequests::class, ['days' => 14])->assertOk()->assertSee('old-client');
});

it('rejects an unknown reason', function () {
    InjectionStopperServer::tool(ListBlockedRequests::class, ['reason' => 'nonsense'])->assertHasErrors();
});

it('summarizes the log per reason with the busiest ip addresses and user agents', function () {
    logEntry('blocked_user_agent', '203.0.113.1', 'python-requests/2.28.0');
    logEntry('blocked_user_agent', '203.0.113.1', 'python-requests/2.28.0');
    logEntry('locked_property', '203.0.113.7', 'Mozilla/5.0');

    InjectionStopperServer::tool(SummarizeBlockedRequests::class)
        ->assertOk()
        ->assertSee('"total":3')
        ->assertSee('"value":"blocked_user_agent"')
        ->assertSee('"value":"203.0.113.1"')
        ->assertSee('"count":2');
});
