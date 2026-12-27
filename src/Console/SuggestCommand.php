<?php

namespace LaravelCspReports\Console;

use LaravelCspReports\Analysis\PolicySuggester;

final class SuggestCommand extends ReportCommand
{
    protected $signature = 'csp-reports:suggest
        {--days=30 : Use CSP violations last seen within this many days}
        {--min=1 : Ignore blocked sources with fewer occurrences}
        {--disposition= : Only "enforce" or "report" violations}';

    protected $description = 'Draft CSP source additions from collected violations (for review; nothing is applied)';

    public function handle(PolicySuggester $suggester): int
    {
        if (! $this->usesDatabase()) {
            return self::FAILURE;
        }

        $days = $this->intOption('days', 30);
        $min = $this->intOption('min', 1);
        $disposition = $this->option('disposition');

        if ($days === null || $min === null) {
            return self::INVALID;
        }

        if ($disposition !== null && ! in_array($disposition, ['enforce', 'report'], true)) {
            $this->components->error('--disposition must be "enforce" or "report".');

            return self::INVALID;
        }

        $results = $this->seenWithin($days)
            ->toBase()
            ->where('type', 'csp-violation')
            ->whereNotNull('effective_directive')
            ->whereNotNull('blocked_url')
            ->when($disposition !== null, fn ($q) => $q->where('disposition', $disposition))
            ->select(['effective_directive', 'blocked_url'])
            ->selectRaw('SUM(occurrences) as total, COUNT(DISTINCT document_url) as pages')
            ->groupBy('effective_directive', 'blocked_url')
            ->get();

        $rows = [];

        foreach ($results as $row) {
            $values = (array) $row;
            $rows[] = [
                'directive' => self::scalar($values['effective_directive'] ?? null),
                'blocked' => self::scalar($values['blocked_url'] ?? null),
                'occurrences' => (int) self::scalar($values['total'] ?? null),
                'pages' => (int) self::scalar($values['pages'] ?? null),
            ];
        }

        $suggestions = $suggester->suggest($rows, $min);

        if ($suggestions === []) {
            $this->components->info("No CSP violations to suggest from in the last {$days} day(s).");

            return self::SUCCESS;
        }

        $this->components->warn('DRAFT - review every line before changing your policy. Nothing has been applied.');
        $this->line("Based on CSP violations last seen in the last {$days} day(s). Blocked resources may be attacks or");
        $this->line('browser extensions; only allow sources you recognise and need.');

        foreach ($suggestions as $directive => $list) {
            $this->newLine();
            $this->line("<options=bold>{$directive}</>");

            foreach ($list as $suggestion) {
                $marker = $suggestion->source !== null && ! $suggestion->risky ? '+' : '?';
                $label = $suggestion->source ?? $suggestion->blocked;
                $this->line(sprintf('  %s %s  (%d occurrence(s) on %d page(s))', $marker, $label, $suggestion->occurrences, $suggestion->pages));

                if ($suggestion->note !== null) {
                    $this->line('      '.$suggestion->note);
                }
            }
        }

        $lines = $suggester->draftLines($suggestions);

        if ($lines !== []) {
            $this->newLine();
            $this->line('Draft additions (merge into the matching directives of your existing policy by hand):');

            foreach ($lines as $line) {
                $this->line('  '.$line);
            }
        }

        return self::SUCCESS;
    }
}
