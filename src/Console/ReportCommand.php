<?php

namespace LaravelCspReports\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use LaravelCspReports\Models\CspReport;

/**
 * @internal
 */
abstract class ReportCommand extends Command
{
    protected function usesDatabase(): bool
    {
        if (config('csp-reports.storage', 'database') === 'database') {
            return true;
        }

        $this->components->error('This command needs csp-reports.storage = "database"; reports are only written to the log.');

        return false;
    }

    protected function intOption(string $name, int $default, int $min = 1): ?int
    {
        $value = $this->option($name);

        if ($value === null || $value === '') {
            return $default;
        }

        if (! is_string($value) || ! ctype_digit($value) || (int) $value < $min) {
            $this->components->error("--{$name} must be an integer of at least {$min}.");

            return null;
        }

        return (int) $value;
    }

    /**
     * @return Builder<CspReport>
     */
    protected function seenWithin(int $days): Builder
    {
        return CspReport::query()->where('last_seen_at', '>=', Date::now()->subDays($days));
    }

    protected static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
