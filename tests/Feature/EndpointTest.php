<?php

namespace LaravelCspReports\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use LaravelCspReports\Events\ReportReceived;
use LaravelCspReports\Models\CspReport;
use LaravelCspReports\Tests\TestCase;

class EndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_route_is_registered_without_the_web_group(): void
    {
        $route = app(Router::class)->getRoutes()->getByName('csp-reports.store');

        $this->assertNotNull($route);
        $this->assertSame('csp-reports', $route->uri());
        $this->assertSame(['POST'], $route->methods());
        $this->assertNotContains('web', $route->gatherMiddleware());
    }

    public function test_accepts_a_legacy_report_uri_report(): void
    {
        $response = $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report');

        $response->assertNoContent();
        $this->assertSame(1, CspReport::query()->count());

        $report = CspReport::query()->sole();
        $this->assertSame('csp-violation', $report->type);
        $this->assertSame('https://www.example.com/account/settings', $report->document_url);
        $this->assertSame('https://cdn.example.net', $report->blocked_url);
        $this->assertSame('script-src-elem', $report->effective_directive);
        $this->assertSame('enforce', $report->disposition);
        $this->assertSame('https://www.example.com/assets/app.js', $report->source_file);
        $this->assertSame(17, $report->line_number);
        $this->assertSame(9, $report->column_number);
        $this->assertSame(200, $report->status_code);
        $this->assertSame('Chrome', $report->user_agent_family);
        $this->assertNull($report->sample);
        $this->assertSame(1, $report->occurrences);
        $this->assertNotNull($report->first_seen_at);
    }

    public function test_legacy_report_with_full_violated_directive_and_inline_sample(): void
    {
        $this->postReport(self::fixture('legacy-inline.json'), 'application/json')->assertNoContent();

        $report = CspReport::query()->sole();
        $this->assertSame('style-src', $report->effective_directive);
        $this->assertSame('inline', $report->blocked_url);
        $this->assertSame(3, $report->line_number);
        $this->assertNull($report->disposition);
        $this->assertSame('body { color: red; }', $report->sample);
    }

    public function test_accepts_a_reporting_api_batch_of_every_supported_type(): void
    {
        $response = $this->postReport(self::fixture('reporting-api-batch.json'), 'application/reports+json');

        $response->assertNoContent();

        $types = CspReport::query()->orderBy('type')->pluck('type')->all();
        $this->assertSame(['coep', 'coop', 'crash', 'csp-violation', 'csp-violation', 'deprecation', 'intervention', 'network-error'], $types);

        $image = CspReport::query()->where('effective_directive', 'img-src')->sole();
        $this->assertSame('data:', $image->blocked_url);
        $this->assertSame('report', $image->disposition);
        $this->assertSame('https://www.example.com/checkout', $image->document_url);
        $this->assertSame('Firefox', $image->user_agent_family);
        $this->assertNull($image->body);

        $eval = CspReport::query()->where('blocked_url', 'eval')->sole();
        $this->assertSame('Safari', $eval->user_agent_family);
        $this->assertSame('alert(document.domain)', $eval->sample);

        $deprecation = CspReport::query()->where('type', 'deprecation')->sole();
        $this->assertSame('UnloadHandler', $deprecation->subtype);
        $this->assertSame('https://www.example.com/js/legacy.js', $deprecation->source_file);
        $this->assertSame(10, $deprecation->line_number);
        $this->assertIsArray($deprecation->body);
        $this->assertSame('https://www.example.com/js/legacy.js', $deprecation->body['sourceFile']);

        $intervention = CspReport::query()->where('type', 'intervention')->sole();
        $this->assertSame('HeavyAdIntervention', $intervention->subtype);
        $this->assertSame('Samsung Internet', $intervention->user_agent_family);

        $coep = CspReport::query()->where('type', 'coep')->sole();
        $this->assertSame('corp', $coep->subtype);
        $this->assertSame('https://images.example.net', $coep->blocked_url);
        $this->assertSame('report', $coep->disposition);
        $this->assertSame('Edge', $coep->user_agent_family);

        $coop = CspReport::query()->where('type', 'coop')->sole();
        $this->assertSame('navigation-from-response', $coop->subtype);
        $this->assertIsArray($coop->body);
        $this->assertSame('https://login.example.org/callback', $coop->body['previousResponseURL']);

        $crash = CspReport::query()->where('type', 'crash')->sole();
        $this->assertSame('oom', $crash->subtype);

        $nel = CspReport::query()->where('type', 'network-error')->sole();
        $this->assertSame('tcp.timed_out', $nel->subtype);
        $this->assertSame('https://www.example.com/api/items', $nel->document_url);
        $this->assertSame(0, $nel->status_code);
        $this->assertIsArray($nel->body);
        $this->assertSame('https://www.example.com/list', $nel->body['referrer']);
        $this->assertSame('203.0.113.20', $nel->body['server_ip']);
    }

    public function test_query_strings_can_be_kept_when_configured(): void
    {
        config()->set('csp-reports.privacy.strip_query', false);

        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();

        $report = CspReport::query()->sole();
        $this->assertSame('https://www.example.com/account/settings?token=abc123&email=user%40example.com', $report->document_url);
        // Blocked URLs are still reduced to their origin by default.
        $this->assertSame('https://cdn.example.net', $report->blocked_url);
    }

    public function test_repeated_reports_are_deduplicated_with_a_counter(): void
    {
        Date::setTestNow('2026-03-01 10:00:00');
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();

        Date::setTestNow('2026-03-02 12:30:00');
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report', [
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
        ])->assertNoContent();
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();

        $report = CspReport::query()->sole();
        $this->assertSame(3, $report->occurrences);
        $this->assertSame('2026-03-01 10:00:00', $report->first_seen_at?->toDateTimeString());
        $this->assertSame('2026-03-02 12:30:00', $report->last_seen_at?->toDateTimeString());

        Date::setTestNow();
    }

    public function test_different_problems_get_different_rows(): void
    {
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();
        $this->postReport(self::fixture('legacy-inline.json'), 'application/csp-report')->assertNoContent();

        $this->assertSame(2, CspReport::query()->count());
    }

    public function test_browser_extension_reports_are_dropped(): void
    {
        Event::fake([ReportReceived::class]);

        $this->postReport(self::fixture('extension-noise.json'), 'application/reports+json')->assertNoContent();

        $this->assertSame(0, CspReport::query()->count());
        Event::assertNotDispatched(ReportReceived::class);
    }

    public function test_configured_patterns_and_types_are_dropped(): void
    {
        config()->set('csp-reports.ignore.patterns', ['#^https://ads\.example\.net#']);
        config()->set('csp-reports.ignore.types', ['crash']);

        $this->postReport(self::fixture('reporting-api-batch.json'), 'application/reports+json')->assertNoContent();

        $this->assertSame(0, CspReport::query()->where('type', 'intervention')->count());
        $this->assertSame(0, CspReport::query()->where('type', 'crash')->count());
        $this->assertSame(1, CspReport::query()->where('type', 'deprecation')->count());
    }

    public function test_reports_from_other_hosts_are_dropped_when_hosts_are_restricted(): void
    {
        config()->set('csp-reports.allowed_document_hosts', ['*.example.org']);
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();
        $this->assertSame(0, CspReport::query()->count());

        config()->set('csp-reports.allowed_document_hosts', ['www.example.com']);
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();
        $this->assertSame(1, CspReport::query()->count());
    }

    public function test_report_received_event_is_dispatched_per_stored_report(): void
    {
        Event::fake([ReportReceived::class]);

        $this->postReport(self::fixture('reporting-api-batch.json'), 'application/reports+json')->assertNoContent();

        Event::assertDispatchedTimes(ReportReceived::class, 8);
        Event::assertDispatched(
            ReportReceived::class,
            fn (ReportReceived $event) => $event->report->type === 'network-error' && $event->report->subtype === 'tcp.timed_out',
        );
    }

    public function test_rejects_unsupported_content_types(): void
    {
        $this->postReport(self::fixture('legacy-report.json'), 'text/plain')->assertStatus(415);
        $this->postReport(self::fixture('legacy-report.json'), 'application/x-www-form-urlencoded')->assertStatus(415);

        $this->assertSame(0, CspReport::query()->count());
    }

    public function test_accepts_content_type_parameters(): void
    {
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report; charset=utf-8')->assertNoContent();

        $this->assertSame(1, CspReport::query()->count());
    }

    public function test_rejects_invalid_json_and_unknown_shapes(): void
    {
        $this->postReport('{"csp-report": ', 'application/csp-report')->assertStatus(400);
        $this->postReport('"just a string"', 'application/csp-report')->assertStatus(400);
        $this->postReport('{"hello": "world"}', 'application/csp-report')->assertStatus(400);
        $this->postReport('{"csp-report": "nope"}', 'application/csp-report')->assertStatus(400);

        $this->assertSame(0, CspReport::query()->count());
    }

    public function test_rejects_deeply_nested_json(): void
    {
        $body = str_repeat('[', 40).str_repeat(']', 40);

        $this->postReport($body, 'application/reports+json')->assertStatus(400);
    }

    public function test_rejects_oversized_bodies(): void
    {
        config()->set('csp-reports.limits.max_body_bytes', 512);

        $this->postReport(self::fixture('reporting-api-batch.json'), 'application/reports+json')->assertStatus(413);
        $this->postReport('[]', 'application/reports+json', ['HTTP_CONTENT_LENGTH' => '100000', 'CONTENT_LENGTH' => '100000'])->assertStatus(413);

        $this->assertSame(0, CspReport::query()->count());
    }

    public function test_batches_are_capped(): void
    {
        config()->set('csp-reports.limits.max_reports_per_request', 2);

        $this->postReport(self::fixture('reporting-api-batch.json'), 'application/reports+json')->assertNoContent();

        $this->assertSame(2, CspReport::query()->count());
    }

    public function test_empty_batches_and_unknown_types_are_accepted_but_not_stored(): void
    {
        $this->postReport('[]', 'application/reports+json')->assertNoContent();
        $this->postReport('[{"type":"future","body":{}}, 42, "x"]', 'application/reports+json')->assertNoContent();

        $this->assertSame(0, CspReport::query()->count());
    }

    public function test_endpoint_is_rate_limited_per_ip(): void
    {
        config()->set('csp-reports.route.rate_limit', 2);

        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertNoContent();
        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report')->assertStatus(429);

        $this->postReport(self::fixture('legacy-report.json'), 'application/csp-report', ['REMOTE_ADDR' => '198.51.100.7'])->assertNoContent();

        $this->assertSame(3, CspReport::query()->sole()->occurrences);
    }

    public function test_get_requests_are_not_routed(): void
    {
        $this->get('/csp-reports')->assertStatus(405);
    }
}
