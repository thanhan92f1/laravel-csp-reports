<?php

namespace LaravelCspReports\Tests\Feature;

use Illuminate\Http\Response;
use Illuminate\Routing\Router;
use LaravelCspReports\Http\Middleware\AddReportingHeaders;
use LaravelCspReports\Tests\Fixtures\SetsPolicyHeader;
use LaravelCspReports\Tests\TestCase;

class ReportingHeadersMiddlewareTest extends TestCase
{
    /**
     * @param  Router  $router
     */
    protected function defineRoutes($router): void
    {
        $router->get('/with-csp', fn () => new Response('ok', 200, [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' https://cdn.example.net;",
        ]))->middleware(AddReportingHeaders::class);

        $router->get('/already-reporting', fn () => new Response('ok', 200, [
            'Content-Security-Policy' => "default-src 'self'; report-uri https://collector.example.org/r; report-to other",
            'Reporting-Endpoints' => 'other="https://collector.example.org/r"',
        ]))->middleware('csp-reports.headers');

        $router->get('/report-only', fn () => new Response('ok', 200, [
            'Content-Security-Policy-Report-Only' => "img-src 'self'",
        ]))->middleware('csp-reports.headers');

        $router->get('/no-csp', fn () => new Response('ok'))->middleware('csp-reports.headers');

        // Simulates a policy package (such as spatie/laravel-csp) that sets
        // the header in an inner middleware.
        $router->get('/inner-policy', fn () => new Response('ok'))
            ->middleware(['csp-reports.headers', SetsPolicyHeader::class]);
    }

    public function test_appends_report_to_and_report_uri_to_an_existing_policy(): void
    {
        $response = $this->get('https://app.example.com/with-csp');

        $response->assertOk();
        $response->assertHeader(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' https://cdn.example.net; report-uri https://app.example.com/csp-reports; report-to csp-endpoint",
        );
        $response->assertHeader(
            'Reporting-Endpoints',
            'csp-endpoint="https://app.example.com/csp-reports", default="https://app.example.com/csp-reports"',
        );
    }

    public function test_existing_reporting_directives_and_endpoints_are_kept(): void
    {
        $response = $this->get('https://app.example.com/already-reporting');

        $response->assertHeader(
            'Content-Security-Policy',
            "default-src 'self'; report-uri https://collector.example.org/r; report-to other",
        );
        $response->assertHeader(
            'Reporting-Endpoints',
            'other="https://collector.example.org/r", csp-endpoint="https://app.example.com/csp-reports", default="https://app.example.com/csp-reports"',
        );
    }

    public function test_report_only_policies_are_edited_too(): void
    {
        $this->get('https://app.example.com/report-only')->assertHeader(
            'Content-Security-Policy-Report-Only',
            "img-src 'self'; report-uri https://app.example.com/csp-reports; report-to csp-endpoint",
        );
    }

    public function test_responses_without_policy_only_get_reporting_endpoints(): void
    {
        $response = $this->get('https://app.example.com/no-csp');

        $response->assertHeaderMissing('Content-Security-Policy');
        $response->assertHeader('Reporting-Endpoints', 'csp-endpoint="https://app.example.com/csp-reports", default="https://app.example.com/csp-reports"');
    }

    public function test_sees_headers_set_by_inner_middleware(): void
    {
        $this->get('https://app.example.com/inner-policy')->assertHeader(
            'Content-Security-Policy',
            "script-src 'nonce-abc'; report-uri https://app.example.com/csp-reports; report-to csp-endpoint",
        );
    }

    public function test_configuration_controls_the_output(): void
    {
        config()->set('csp-reports.reporting.endpoint_url', 'https://reports.example.org/collect');
        config()->set('csp-reports.reporting.group', 'security');
        config()->set('csp-reports.reporting.register_default', false);
        config()->set('csp-reports.reporting.add_report_uri', false);

        $response = $this->get('https://app.example.com/with-csp');

        $response->assertHeader(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' https://cdn.example.net; report-to security",
        );
        $response->assertHeader('Reporting-Endpoints', 'security="https://reports.example.org/collect"');
    }

    public function test_report_to_can_be_disabled(): void
    {
        config()->set('csp-reports.reporting.add_report_to', false);

        $response = $this->get('https://app.example.com/with-csp');

        $response->assertHeader(
            'Content-Security-Policy',
            "default-src 'self'; script-src 'self' https://cdn.example.net; report-uri https://app.example.com/csp-reports",
        );
        $response->assertHeaderMissing('Reporting-Endpoints');
    }
}
