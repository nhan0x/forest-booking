<?php

namespace App\Modules\Reporting\Application;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Lightweight version-bumped cache for dashboard and report queries.
 *
 * Works identically on Redis (production) and file/array stores (local/tests)
 * without requiring cache tags. Any data mutation bumps the version key so
 * stale numbers are never shown, while repeated polls hit cache in <1ms.
 */
final class DashboardCache
{
    private const VERSION_KEY = 'forest:dashboard:version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function flush(): void
    {
        $next = self::version() + 1;
        Cache::forever(self::VERSION_KEY, $next);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $scope, Closure $callback): mixed
    {
        $ttl = (int) config('sample_sheets.dashboard_cache_ttl', 300);
        if ($ttl <= 0) {
            return $callback();
        }

        $key = 'forest:dashboard:v'.self::version().':'.$scope;

        return Cache::remember($key, $ttl, $callback);
    }
}
