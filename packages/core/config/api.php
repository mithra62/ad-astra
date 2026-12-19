<?php

/**
 * Tunables for the REST API layer. Publish this file (php artisan
 * vendor:publish --tag=adastra-config) to override it at the app's
 * config/ root.
 */

return [
    'logging' => [
        /*
         * How many days of api_logs rows to keep. PruneApiLogs (scheduled
         * daily) deletes anything older. 0 means keep forever.
         */
        'retention_days' => (int) env('API_LOG_RETENTION_DAYS', 90),
    ],
];
