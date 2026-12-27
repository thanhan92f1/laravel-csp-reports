<?php

namespace LaravelCspReports;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use LaravelCspReports\Console\PruneCommand;
use LaravelCspReports\Console\SuggestCommand;
use LaravelCspReports\Console\SummaryCommand;
use LaravelCspReports\Http\Controllers\ReportController;
use LaravelCspReports\Http\Middleware\AddReportingHeaders;
use LaravelCspReports\Storage\DatabaseReportStore;
use LaravelCspReports\Storage\LogReportStore;
use LaravelCspReports\Storage\ReportStore;
use LaravelCspReports\Support\NoiseFilter;
use LaravelCspReports\Support\ReportingHeaders;
use LaravelCspReports\Support\ReportNormalizer;

class CspReportsServiceProvider extends ServiceProvider
{
    public const RATE_LIMITER = 'csp-reports';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/csp-reports.php', 'csp-reports');

        $this->app->bind(ReportNormalizer::class, fn (Application $app) => ReportNormalizer::fromConfig($app->make(Repository::class)));
        $this->app->bind(NoiseFilter::class, fn (Application $app) => NoiseFilter::fromConfig($app->make(Repository::class)));
        $this->app->bind(ReportingHeaders::class, fn (Application $app) => ReportingHeaders::fromConfig(
            $app->make(Repository::class),
            $app->make(UrlGenerator::class),
            $app->make(Router::class),
        ));

        $this->app->bind(ReportStore::class, function (Application $app): ReportStore {
            $config = $app->make(Repository::class);

            if ($config->get('csp-reports.storage') === 'log') {
                $channel = $config->get('csp-reports.log.channel');
                $level = $config->get('csp-reports.log.level');

                return new LogReportStore(
                    is_string($channel) && $channel !== '' ? $channel : null,
                    is_string($level) && $level !== '' ? $level : 'warning',
                );
            }

            return new DatabaseReportStore;
        });
    }

    public function boot(): void
    {
        $config = $this->app->make(Repository::class);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/csp-reports.php' => $this->app->configPath('csp-reports.php'),
            ], 'csp-reports-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => $this->app->databasePath('migrations'),
            ], 'csp-reports-migrations');

            $this->commands([
                SummaryCommand::class,
                SuggestCommand::class,
                PruneCommand::class,
            ]);
        }

        if ($config->get('csp-reports.storage', 'database') === 'database' && $config->get('csp-reports.database.load_migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('csp-reports.headers', AddReportingHeaders::class);

        RateLimiter::for(self::RATE_LIMITER, function (Request $request) use ($config): Limit {
            $perMinute = $config->get('csp-reports.route.rate_limit', 120);

            return is_numeric($perMinute) && (int) $perMinute > 0
                ? Limit::perMinute((int) $perMinute)->by('csp-reports|'.($request->ip() ?? 'unknown'))
                : Limit::none();
        });

        if ($config->get('csp-reports.route.enabled', true)) {
            $this->registerRoute($router, $config);
        }
    }

    private function registerRoute(Router $router, Repository $config): void
    {
        $path = $config->get('csp-reports.route.path');
        $name = $config->get('csp-reports.route.name');
        $domain = $config->get('csp-reports.route.domain');
        $middleware = $config->get('csp-reports.route.middleware');

        $action = [
            'uses' => ReportController::class,
            'middleware' => [
                ...(is_array($middleware) ? array_values($middleware) : []),
                ThrottleRequests::class.':'.self::RATE_LIMITER,
            ],
        ];

        if (is_string($name) && $name !== '') {
            $action['as'] = $name;
        }

        if (is_string($domain) && $domain !== '') {
            $action['domain'] = $domain;
        }

        $router->post(is_string($path) && $path !== '' ? $path : 'csp-reports', $action);
    }
}
