<?php

namespace LaravelCspReports\Console;

use Illuminate\Database\Eloquent\Builder;
use LaravelCspReports\Models\CspReport;

final class SummaryCommand extends ReportCommand
{
    protected $signature = 'csp-reports:summary
        {--days=7 : Include reports last seen within this many days}
        {--limit=10 : Rows per table}
        {--type= : Only this report type (e.g. csp-violation, deprecation)}';

    protected $description = 'Show the top report types, directives, blocked URLs and pages';

    public function handle(): int
    {
        if (! $this->usesDatabase()) {
            return self::FAILURE;
        }

        $days = $this->intOption('days', 7);
        $limit = $this->intOption('limit', 10);

        if ($days === null || $limit === null) {
            return self::INVALID;
        }

        $type = $this->option('type');
        $type = is_string($type) && $type !== '' ? strtolower($type) : null;

        $total = (int) $this->filtered($days, $type)->sum('occurrences');
        $distinct = $this->filtered($days, $type)->count();

        if ($distinct === 0) {
            $this->components->info("No reports seen in the last {$days} day(s).");

            return self::SUCCESS;
        }

        $this->components->info("{$total} occurrence(s) of {$distinct} distinct report(s) seen in the last {$days} day(s).");
        $this->line('Counts include earlier occurrences of reports that were seen again in this period.');

        foreach ([
            'type' => 'Type',
            'effective_directive' => 'Effective directive',
            'blocked_url' => 'Blocked URL',
            'document_url' => 'Page',
            'subtype' => 'Subtype',
        ] as $column => $label) {
            $rows = $this->top($this->filtered($days, $type), $column, $limit);

            if ($rows !== []) {
                $this->newLine();
                $this->table([$label, 'Occurrences', 'Distinct'], $rows);
            }
        }

        return self::SUCCESS;
    }

    /**
     * @return Builder<CspReport>
     */
    private function filtered(int $days, ?string $type): Builder
    {
        $query = $this->seenWithin($days);

        return $type === null ? $query : $query->where('type', $type);
    }

    /**
     * @param  Builder<CspReport>  $query
     * @return list<array{string, string, string}>
     */
    private function top(Builder $query, string $column, int $limit): array
    {
        $rows = [];

        $results = $query->toBase()
            ->whereNotNull($column)
            ->select($column.' as label')
            ->selectRaw('SUM(occurrences) as total, COUNT(*) as distinct_count')
            ->groupBy($column)
            ->orderByDesc('total')
            ->orderBy($column)
            ->limit($limit)
            ->get();

        foreach ($results as $row) {
            $values = (array) $row;
            $rows[] = [self::scalar($values['label'] ?? null), self::scalar($values['total'] ?? null), self::scalar($values['distinct_count'] ?? null)];
        }

        return $rows;
    }
}
