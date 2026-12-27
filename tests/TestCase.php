<?php

namespace LaravelCspReports\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use LaravelCspReports\CspReportsServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected const CHROME_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [CspReportsServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('app.url', 'https://app.example.com');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
    }

    protected static function fixture(string $name): string
    {
        $contents = file_get_contents(__DIR__.'/Fixtures/'.$name);

        if ($contents === false) {
            throw new \RuntimeException("Missing fixture {$name}");
        }

        return $contents;
    }

    /**
     * POST a raw body to the collection endpoint the way a browser does.
     *
     * @param  array<string, string>  $server
     */
    protected function postReport(string $body, string $contentType, array $server = [], string $uri = '/csp-reports'): TestResponse
    {
        return $this->call('POST', $uri, [], [], [], [
            'CONTENT_TYPE' => $contentType,
            'HTTP_USER_AGENT' => self::CHROME_UA,
            'REMOTE_ADDR' => '192.0.2.10',
            ...$server,
        ], $body);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function command(string $name, array $parameters = []): PendingCommand
    {
        $command = $this->artisan($name, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
