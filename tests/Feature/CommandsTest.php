<?php

namespace LaravelCspReports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use LaravelCspReports\Models\CspReport;
use LaravelCspReports\Tests\TestCase;

class CommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Date::setTestNow('2026-06-15 12:00:00');
    }

    protected function tearDown(): void
    {
        Date::setTestNow();

        parent::tearDown();
    }

    public function test_summary_lists_top_directives_blocked_urls_and_pages(): void
    {
        $this->seedReports();

        $this->command('csp-reports:summary', ['--days' => '7'])
            ->expectsOutputToContain('62 occurrence(s) of 4 distinct report(s)')
            ->expectsOutputToContain('script-src-elem')
            ->expectsOutputToContain('https://cdn.example.net')
            ->expectsOutputToContain('https://www.example.com/checkout')
            ->expectsOutputToContain('UnloadHandler')
            ->doesntExpectOutputToContain('https://old.example.net')
            ->assertSuccessful();
    }

    public function test_summary_can_filter_by_type(): void
    {
        $this->seedReports();

        $this->command('csp-reports:summary', ['--type' => 'deprecation'])
            ->expectsOutputToContain('2 occurrence(s) of 1 distinct report(s)')
            ->doesntExpectOutputToContain('script-src-elem')
            ->assertSuccessful();
    }

    public function test_summary_with_no_reports(): void
    {
        $this->command('csp-reports:summary')
            ->expectsOutputToContain('No reports seen in the last 7 day(s).')
            ->assertSuccessful();
    }

    public function test_summary_rejects_invalid_options(): void
    {
        $this->command('csp-reports:summary', ['--days' => 'abc'])->assertExitCode(2);
    }

    public function test_suggest_drafts_sources_grouped_by_directive(): void
    {
        $this->seedReports();

        $this->command('csp-reports:suggest')
            ->expectsOutputToContain('DRAFT')
            ->expectsOutputToContain('nothing has been applied to your policy')
            ->expectsOutputToContain('script-src-elem')
            ->expectsOutputToContain('+ https://cdn.example.net  (40 occurrence(s) on 2 page(s))')
            ->expectsOutputToContain('? inline')
            ->expectsOutputToContain("'nonce-...'")
            ->expectsOutputToContain('script-src-elem https://cdn.example.net;')
            ->doesntExpectOutputToContain('https://old.example.net')
            ->assertSuccessful();
    }

    public function test_suggest_respects_min_and_disposition(): void
    {
        $this->seedReports();

        $this->command('csp-reports:suggest', ['--min' => '30', '--disposition' => 'enforce'])
            ->expectsOutputToContain('https://cdn.example.net')
            ->doesntExpectOutputToContain('? inline')
            ->assertSuccessful();

        $this->command('csp-reports:suggest', ['--disposition' => 'bogus'])->assertExitCode(2);
    }

    public function test_suggest_with_nothing_to_suggest(): void
    {
        $this->command('csp-reports:suggest')
            ->expectsOutputToContain('No CSP violations to suggest from')
            ->assertSuccessful();
    }

    public function test_prune_deletes_reports_outside_the_retention_window(): void
    {
        $this->seedReports();
        config()->set('csp-reports.retention_days', 30);

        $this->command('csp-reports:prune', ['--dry-run' => true])
            ->expectsOutputToContain('1 report(s) last seen before 2026-05-16 12:00:00 would be deleted.')
            ->assertSuccessful()
            ->run();
        $this->assertSame(5, CspReport::query()->count());

        $this->command('csp-reports:prune')
            ->expectsOutputToContain('Deleted 1 report(s)')
            ->assertSuccessful()
            ->run();

        $this->assertSame(4, CspReport::query()->count());
        $this->assertSame(0, CspReport::query()->where('blocked_url', 'https://old.example.net')->count());
    }

    public function test_prune_days_option_overrides_the_configuration(): void
    {
        $this->seedReports();

        $this->command('csp-reports:prune', ['--days' => '1'])->assertSuccessful()->run();

        $this->assertSame(1, CspReport::query()->count());
    }

    public function test_prune_with_retention_disabled(): void
    {
        $this->seedReports();
        config()->set('csp-reports.retention_days', 0);

        $this->command('csp-reports:prune')
            ->expectsOutputToContain('Retention is disabled')
            ->assertSuccessful()
            ->run();

        $this->assertSame(5, CspReport::query()->count());
    }

    public function test_model_prune_uses_the_retention_setting(): void
    {
        $this->seedReports();
        config()->set('csp-reports.retention_days', 30);

        $this->command('model:prune', ['--model' => [CspReport::class]])->assertSuccessful()->run();

        $this->assertSame(4, CspReport::query()->count());
    }

    private function seedReports(): void
    {
        $now = Date::now();

        $rows = [
            ['csp-violation', 'https://www.example.com/checkout', 'https://cdn.example.net', 'script-src-elem', 'enforce', null, 25, $now->copy()->subHours(2)],
            ['csp-violation', 'https://www.example.com/', 'https://cdn.example.net', 'script-src-elem', 'enforce', null, 15, $now->copy()->subHours(30)],
            ['csp-violation', 'https://www.example.com/', 'inline', 'script-src-elem', 'report', null, 20, $now->copy()->subDays(3)],
            ['deprecation', 'https://www.example.com/legacy', null, null, null, 'UnloadHandler', 2, $now->copy()->subDays(5)],
            ['csp-violation', 'https://www.example.com/', 'https://old.example.net', 'img-src', 'enforce', null, 9, $now->copy()->subDays(45)],
        ];

        foreach ($rows as $i => [$type, $document, $blocked, $directive, $disposition, $subtype, $occurrences, $seen]) {
            CspReport::query()->create([
                'fingerprint' => hash('sha256', (string) $i),
                'type' => $type,
                'document_url' => $document,
                'blocked_url' => $blocked,
                'effective_directive' => $directive,
                'disposition' => $disposition,
                'subtype' => $subtype,
                'occurrences' => $occurrences,
                'first_seen_at' => $seen->copy()->subDay(),
                'last_seen_at' => $seen,
            ]);
        }
    }
}
