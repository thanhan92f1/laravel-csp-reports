<?php

namespace LaravelCspReports\Storage;

use Illuminate\Support\Facades\Log;
use LaravelCspReports\NormalizedReport;

/**
 * Writes every accepted report to a log channel; nothing is kept in the
 * database, so deduplication and the summary commands are unavailable.
 */
final class LogReportStore implements ReportStore
{
    public function __construct(
        private readonly ?string $channel = null,
        private readonly string $level = 'warning',
    ) {}

    public function store(NormalizedReport $report): void
    {
        Log::channel($this->channel)->log(
            $this->level,
            "Browser report received: {$report->type}",
            ['fingerprint' => $report->fingerprint()] + $report->toArray(),
        );
    }
}
