<?php

namespace LaravelCspReports\Storage;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use LaravelCspReports\Models\CspReport;
use LaravelCspReports\NormalizedReport;

/**
 * Stores one row per fingerprint and counts repeated occurrences.
 */
final class DatabaseReportStore implements ReportStore
{
    public function store(NormalizedReport $report): void
    {
        $fingerprint = $report->fingerprint();

        if ($this->increment($fingerprint, $report) > 0) {
            return;
        }

        $now = Date::now();

        try {
            CspReport::query()->create([
                'fingerprint' => $fingerprint,
                'type' => $report->type,
                'subtype' => $report->subtype,
                'document_url' => $report->documentUrl,
                'blocked_url' => $report->blockedUrl,
                'effective_directive' => $report->effectiveDirective,
                'disposition' => $report->disposition,
                'source_file' => $report->sourceFile,
                'line_number' => $report->lineNumber,
                'column_number' => $report->columnNumber,
                'status_code' => $report->statusCode,
                'user_agent_family' => $report->userAgentFamily,
                'sample' => $report->sample,
                'body' => $report->body,
                'occurrences' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another request inserted the same fingerprint concurrently.
            $this->increment($fingerprint, $report);
        }
    }

    private function increment(string $fingerprint, NormalizedReport $report): int
    {
        $latest = ['last_seen_at' => Date::now()];

        if ($report->userAgentFamily !== null) {
            $latest['user_agent_family'] = $report->userAgentFamily;
        }

        if ($report->sample !== null) {
            $latest['sample'] = $report->sample;
        }

        return CspReport::query()
            ->where('fingerprint', $fingerprint)
            ->increment('occurrences', 1, $latest);
    }
}
