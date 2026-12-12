<?php

namespace App\Domains\Monitoring;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The retention of error lines (`logErrorRetentionDays`, ADR 0117). The old app kept its error lines in `app_logs`;
 * the nieuwe stack has no such table. The error lines it does keep are the failed background jobs (`failed_jobs`,
 * with the exception text) and the resolved incidents of the monitoring; both are removed after so many days, once a
 * day by the scheduler. Open incidents always stay.
 */
final class ErrorRetention
{
    public function __construct(private readonly Settings $settings, private readonly Monitor $monitor) {}

    /**
     * @return array{failed_jobs: int, incidents: int}
     */
    public function prune(): array
    {
        $days = $this->settings->int('logErrorRetentionDays');

        return [
            // Framework table without a tenant column: there is one organisation (ADR 0011).
            'failed_jobs' => DB::table('failed_jobs')->where('failed_at', '<', CarbonImmutable::now()->subDays($days))->delete(),
            'incidents' => $this->monitor->prune($days),
        ];
    }
}
