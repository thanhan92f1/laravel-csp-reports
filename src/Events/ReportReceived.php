<?php

namespace LaravelCspReports\Events;

use LaravelCspReports\NormalizedReport;

/**
 * Dispatched for every report that passed noise filtering and was stored.
 * Listen to it for custom alerting (chat notifications, metrics, ...).
 */
final class ReportReceived
{
    public function __construct(
        public readonly NormalizedReport $report,
    ) {}
}
