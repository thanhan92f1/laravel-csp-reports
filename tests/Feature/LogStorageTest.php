<?php

namespace LaravelCspReports\Tests\Feature;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use LaravelCspReports\Events\ReportReceived;
use LaravelCspReports\Tests\TestCase;

class LogStorageTest extends TestCase
{
    private string $logFile;

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $this->logFile = sys_get_temp_dir().'/csp-reports-'.bin2hex(random_bytes(6)).'.log';

        $app['config']->set('csp-reports.storage', 'log');
        $app['config']->set('csp-reports.log.channel', 'csp');
        $app['config']->set('logging.channels.csp', [
            'driver' => 'single',
            'path' => $this->logFile,
            'level' => 'debug',
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }

        parent::tearDown();
    }

    public function test_reports_are_written_to_the_log_channel_only(): void
    {
        Event::fake([ReportReceived::class]);

        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();

        $this->assertFileExists($this->logFile);
        $log = (string) file_get_contents($this->logFile);
        $this->assertStringContainsString('WARNING: Browser report received: csp-violation', $log);
        $this->assertStringContainsString('"blocked_url":"https://cdn.example.net"', $log);
        $this->assertStringContainsString('"fingerprint":"', $log);
        $this->assertStringNotContainsString('token=abc123', $log);

        $this->assertFalse(Schema::hasTable('csp_reports'));
        Event::assertDispatchedTimes(ReportReceived::class, 1);
    }

    public function test_database_commands_refuse_to_run(): void
    {
        $this->command('csp-reports:summary')->assertExitCode(1);
        $this->command('csp-reports:suggest')->assertExitCode(1);
        $this->command('csp-reports:prune')
            ->expectsOutputToContain('nothing to prune')
            ->assertSuccessful();
    }
}
