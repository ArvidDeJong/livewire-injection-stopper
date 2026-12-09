<?php

declare(strict_types=1);

namespace Darvis\LivewireInjectionStopper\Models;

use Darvis\LivewireInjectionStopper\LivewireInjectionStopperManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One blocked request in the injection log. Written by LivewireInjectionStopperManager::reject()
 * while database_log.enabled is true, removed by model:prune after database_log.retention_days.
 *
 * @property int $id
 * @property string $reason
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string $method
 * @property string $url
 * @property string|null $exception
 * @property string|null $message
 * @property Carbon|null $created_at
 */
class InjectionLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $table = 'injection_log';

    protected $guarded = [];

    /**
     * Entries older than the retention, for php artisan model:prune.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = app(LivewireInjectionStopperManager::class)->databaseLogRetentionDays();

        return static::query()->where('created_at', '<', now()->subDays($days));
    }
}
