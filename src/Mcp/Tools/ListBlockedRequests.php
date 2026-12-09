<?php

declare(strict_types=1);

namespace Darvis\LivewireInjectionStopper\Mcp\Tools;

use Darvis\LivewireInjectionStopper\Events\RequestBlocked;
use Darvis\LivewireInjectionStopper\Models\InjectionLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List blocked requests from the injection log, newest first. Filter by reason, by IP address and by the number of days back (default 7). Every entry has the time, reason, IP address, user agent, method, URL and, for a silenced Livewire exception, its class and message. Returns at most limit entries (default 50, at most 500). No match is an empty list, not an error.')]
#[IsReadOnly]
class ListBlockedRequests extends Tool
{
    public const REASONS = [
        RequestBlocked::BLOCKED_IP,
        RequestBlocked::BLOCKED_USER_AGENT,
        RequestBlocked::SUSPICIOUS_PAYLOAD,
        RequestBlocked::LOCKED_PROPERTY,
        RequestBlocked::FORGED_CALL,
    ];

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->min(1)->max(365)->default(7)
                ->description('How many days back to look.'),
            'ip' => $schema->string()
                ->description('Only requests from this exact IP address.'),
            'limit' => $schema->integer()->min(1)->max(500)->default(50)
                ->description('The maximum number of entries to return.'),
            'reason' => $schema->string()->enum(self::REASONS)
                ->description('Only requests blocked for this reason.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'ip' => ['nullable', 'string', 'max:45'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:500'],
            'reason' => ['nullable', 'string', 'in:'.implode(',', self::REASONS)],
        ]);

        $entries = InjectionLog::query()
            ->where('created_at', '>=', now()->subDays((int) ($validated['days'] ?? 7)))
            ->when($validated['ip'] ?? null, fn ($query, $ip) => $query->where('ip', $ip))
            ->when($validated['reason'] ?? null, fn ($query, $reason) => $query->where('reason', $reason))
            ->latest('id')
            ->limit((int) ($validated['limit'] ?? 50))
            ->get()
            ->map(fn (InjectionLog $entry): array => [
                'blocked_at' => $entry->created_at?->toIso8601String(),
                'reason' => $entry->reason,
                'ip' => $entry->ip,
                'user_agent' => $entry->user_agent,
                'method' => $entry->method,
                'url' => $entry->url,
                'exception' => $entry->exception,
                'message' => $entry->message,
            ])
            ->all();

        return Response::json($entries);
    }
}
