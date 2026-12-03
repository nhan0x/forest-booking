<?php

namespace App\Modules\Reporting\Application;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Lightweight version-bumped cache for dashboard and report queries.
 *
 * Works identically on Redis (production) and file/array stores (local/tests)
 * without requiring cache tags. Any data mutation bumps the version key so
 * stale numbers are never shown, while repeated polls hit cache in <1ms.
 * Cache failures degrade gracefully to live computation rather than 500ing.
 */
final class DashboardCache
{
    private const VERSION_KEY = 'forest:dashboard:v2:version';

    public static function version(): int
    {
        try {
            return (int) Cache::get(self::VERSION_KEY, 1);
        } catch (Throwable $e) {
            report($e);

            return 1;
        }
    }

    public static function flush(): void
    {
        try {
            $next = self::version() + 1;
            Cache::forever(self::VERSION_KEY, $next);
        } catch (Throwable $e) {
            report($e);
        }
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

        try {
            $key = 'forest:dashboard:v2:'.self::version().':'.$scope;

            return Cache::remember($key, $ttl, $callback);
        } catch (Throwable $e) {
            report($e);

            return $callback();
        }
    }
}
