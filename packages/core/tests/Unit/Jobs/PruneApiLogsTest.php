<?php

namespace Tests\Unit\Jobs;

use AdAstra\Jobs\PruneApiLogs;
use AdAstra\Models\ApiLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PruneApiLogsTest extends TestCase
{
    use RefreshDatabase;

    public function test_logs_within_retention_window_are_kept(): void
    {
        $log = $this->apiLog(daysAgo: 30); // inside the 90-day window

        (new PruneApiLogs())->handle();

        $this->assertDatabaseHas('api_logs', ['id' => $log->id]);
    }

    // -------------------------------------------------------------------------
    // Retention window
    // -------------------------------------------------------------------------

    private function apiLog(int $daysAgo): ApiLog
    {
        $log = ApiLog::factory()->create();

        DB::table('api_logs')
            ->where('id', $log->id)
            ->update(['created_at' => now()->subDays($daysAgo)]);

        return $log;
    }

    public function test_logs_outside_retention_window_are_deleted(): void
    {
        $log = $this->apiLog(daysAgo: 91); // past the 90-day window

        (new PruneApiLogs())->handle();

        $this->assertDatabaseMissing('api_logs', ['id' => $log->id]);
    }

    public function test_logs_exactly_at_boundary_are_kept(): void
    {
        $log = $this->apiLog(daysAgo: 90);

        (new PruneApiLogs())->handle();

        $this->assertDatabaseHas('api_logs', ['id' => $log->id]);
    }

    public function test_only_old_logs_are_pruned_leaving_recent_ones_intact(): void
    {
        $old = $this->apiLog(daysAgo: 91);
        $recent = $this->apiLog(daysAgo: 10);

        (new PruneApiLogs())->handle();

        $this->assertDatabaseMissing('api_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('api_logs', ['id' => $recent->id]);
    }

    // -------------------------------------------------------------------------
    // Configurable retention (api.logging.retention_days)
    // -------------------------------------------------------------------------

    public function test_default_retention_is_90_days(): void
    {
        $this->assertSame(90, config('api.logging.retention_days'));
    }

    public function test_configured_retention_window_is_honoured(): void
    {
        config(['api.logging.retention_days' => 7]);

        $old = $this->apiLog(daysAgo: 8);
        $recent = $this->apiLog(daysAgo: 6);

        (new PruneApiLogs())->handle();

        $this->assertDatabaseMissing('api_logs', ['id' => $old->id]);
        $this->assertDatabaseHas('api_logs', ['id' => $recent->id]);
    }

    public function test_zero_retention_keeps_logs_forever(): void
    {
        config(['api.logging.retention_days' => 0]);

        $ancient = $this->apiLog(daysAgo: 3650);

        (new PruneApiLogs())->handle();

        $this->assertDatabaseHas('api_logs', ['id' => $ancient->id]);
    }

    // -------------------------------------------------------------------------
    // No self-rescheduling
    // -------------------------------------------------------------------------

    public function test_handle_does_not_dispatch_another_job(): void
    {
        Queue::fake();

        (new PruneApiLogs())->handle();

        Queue::assertNothingPushed();
    }
}
