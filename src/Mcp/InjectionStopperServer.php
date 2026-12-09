<?php

declare(strict_types=1);

namespace Darvis\LivewireInjectionStopper\Mcp;

use Darvis\LivewireInjectionStopper\Mcp\Tools\ListBlockedRequests;
use Darvis\LivewireInjectionStopper\Mcp\Tools\SummarizeBlockedRequests;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('Livewire Injection Stopper')]
#[Instructions('Reads the injection log of this Laravel app: every request that darvis/livewire-injection-stopper blocked, while its database log is enabled. Start with summarize-blocked-requests for the totals per reason and the busiest IP addresses and user agents over a number of days, then use list-blocked-requests to see the requests themselves, filtered by reason or IP. The reasons are blocked_ip (a listed IP address), blocked_user_agent (a scripted client or crawler), suspicious_payload (an array sent to a scalar Livewire property), locked_property (an attempt to change a #[Locked] property) and forged_call (a Livewire call no page of the site makes). Entries older than the retention are removed. Both tools only read; this server cannot block, unblock or delete anything.')]
class InjectionStopperServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    protected array $tools = [
        SummarizeBlockedRequests::class,
        ListBlockedRequests::class,
    ];
}
