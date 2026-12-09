<?php

declare(strict_types=1);

namespace Darvis\LivewireInjectionStopper\Mcp\Tools;

use Darvis\LivewireInjectionStopper\Models\InjectionLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Summarize the injection log over a number of days back (default 7): the total number of blocked requests, the number per reason, and the ten IP addresses and ten user agents that were blocked most often, each with its count.')]
#[IsReadOnly]
class SummarizeBlockedRequests extends Tool
{
    private const TOP = 10;

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->min(1)->max(365)->default(7)
                ->description('How many days back to look.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $days = (int) ($validated['days'] ?? 7);
        $since = now()->subDays($days);

        return Response::json([
            'days' => $days,
            'since' => $since->toIso8601String(),
            'total' => InjectionLog::query()->where('created_at', '>=', $since)->count(),
            'per_reason' => $this->countBy('reason', $since),
            'top_ips' => $this->countBy('ip', $since, self::TOP),
            'top_user_agents' => $this->countBy('user_agent', $since, self::TOP),
        ]);
    }

    /**
     * @return array<int, array{value: string|null, count: int}>
     */
    private function countBy(string $column, \DateTimeInterface $since, ?int $limit = null): array
    {
        return InjectionLog::query()
            ->where('created_at', '>=', $since)
            ->select($column.' as value')
            ->selectRaw('count(*) as aggregate')
            ->groupBy($column)
            ->orderByDesc('aggregate')
            ->when($limit !== null, fn ($query) => $query->limit((int) $limit))
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['value' => $row->value, 'count' => (int) $row->aggregate])
            ->all();
    }
}
