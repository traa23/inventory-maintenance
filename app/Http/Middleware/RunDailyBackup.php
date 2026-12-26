<?php

namespace App\Http\Middleware;

use App\Services\BackupArchive;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Create the backup of the day after the first response, so no task scheduler is needed.
 */
class RunDailyBackup
{
    public function __construct(private readonly BackupArchive $backups) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * A failed backup is reported and tried again after an hour.
     */
    public function terminate(Request $request, Response $response): void
    {
        if (! config('backup.auto') || ! $request->user()) {
            return;
        }

        try {
            if ($this->backups->isDue() && Cache::add('daily-backup-attempt', true, now()->addHour())) {
                set_time_limit(300);
                $this->backups->create();
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
