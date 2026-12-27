<?php

namespace LaravelCspReports\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;

/**
 * One distinct report (by fingerprint) with its occurrence counter.
 *
 * @property int $id
 * @property string $fingerprint
 * @property string $type
 * @property string|null $subtype
 * @property string|null $document_url
 * @property string|null $blocked_url
 * @property string|null $effective_directive
 * @property string|null $disposition
 * @property string|null $source_file
 * @property int|null $line_number
 * @property int|null $column_number
 * @property int|null $status_code
 * @property string|null $user_agent_family
 * @property string|null $sample
 * @property array<mixed>|null $body
 * @property int $occurrences
 * @property Carbon|null $first_seen_at
 * @property Carbon|null $last_seen_at
 */
class CspReport extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $guarded = ['id'];

    public function getTable(): string
    {
        $table = config('csp-reports.database.table');

        return is_string($table) && $table !== '' ? $table : 'csp_reports';
    }

    public function getConnectionName(): ?string
    {
        $connection = config('csp-reports.database.connection');

        return is_string($connection) && $connection !== '' ? $connection : parent::getConnectionName();
    }

    /**
     * Rows that have not been seen within the retention window.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        $days = static::retentionDays();

        if ($days === null) {
            return static::query()->whereRaw('1 = 0');
        }

        return static::query()->where('last_seen_at', '<', Date::now()->subDays($days));
    }

    /**
     * Configured retention in days, or null when pruning is disabled.
     */
    public static function retentionDays(): ?int
    {
        $days = config('csp-reports.retention_days');

        return is_numeric($days) && (int) $days > 0 ? (int) $days : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'array',
            'line_number' => 'integer',
            'column_number' => 'integer',
            'status_code' => 'integer',
            'occurrences' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }
}
