<?php

namespace AdAstra\Jobs;

use AdAstra\Models\ApiLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PruneApiLogs implements ShouldQueue
{
    use Queueable;

    /**
     * Delete api_logs rows that fall outside the retention window defined by
     * ApiLog::prunable() (config api.logging.retention_days, set with
     * API_LOG_RETENTION_DAYS; 0 = keep forever). Scheduled daily at 02:00 in
     * routes/console.php.
     *
     * To prune immediately from the shell at any time:
     *   php artisan model:prune --model="AdAstra\Models\ApiLog"
     */
    public function handle(): void
    {
        (new ApiLog())->pruneAll();
    }
}
