<?php

namespace LaravelCspReports\Console;

use Illuminate\Support\Facades\Date;
use LaravelCspReports\Models\CspReport;

final class PruneCommand extends ReportCommand
{
    protected $signature = 'csp-reports:prune
        {--days= : Delete reports not seen for this many days (defaults to csp-reports.retention_days)}
        {--dry-run : Only count the reports that would be deleted}';

    protected $description = 'Delete stored reports that have not been seen within the retention period';

    public function handle(): int
    {
        if (config('csp-reports.storage', 'database') !== 'database') {
            $this->components->info('Reports are written to the log only; nothing to prune.');

            return self::SUCCESS;
        }

        $days = CspReport::retentionDays();

        if ($this->option('days') !== null) {
            $days = $this->intOption('days', 30);

            if ($days === null) {
                return self::INVALID;
            }
        }

        if ($days === null) {
            $this->components->info('Retention is disabled (csp-reports.retention_days); nothing pruned.');

            return self::SUCCESS;
        }

        $cutoff = Date::now()->subDays($days);
        $query = fn () => CspReport::query()->where('last_seen_at', '<', $cutoff);

        if ($this->option('dry-run')) {
            $this->components->info(sprintf('%d report(s) last seen before %s would be deleted.', $query()->count(), $cutoff->toDateTimeString()));

            return self::SUCCESS;
        }

        $deleted = 0;

        do {
            $ids = $query()->orderBy('id')->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : (int) CspReport::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        $this->components->info(sprintf('Deleted %d report(s) last seen before %s.', $deleted, $cutoff->toDateTimeString()));

        return self::SUCCESS;
    }
}
