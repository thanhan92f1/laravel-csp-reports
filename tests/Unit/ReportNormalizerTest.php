<?php

namespace LaravelCspReports\Tests\Unit;

use LaravelCspReports\NormalizedReport;
use LaravelCspReports\Support\InvalidReportException;
use LaravelCspReports\Support\ReportNormalizer;
use LaravelCspReports\Support\UrlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ReportNormalizerTest extends TestCase
{
    private const TYPES = ['csp-violation', 'coep', 'coop', 'deprecation', 'intervention', 'crash', 'network-error'];

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function blockedValues(): iterable
    {
        yield 'inline' => ['inline', 'inline'];
        yield 'eval' => ['eval', 'eval'];
        yield 'wasm-eval' => ['wasm-eval', 'wasm-eval'];
        yield 'trusted types' => ['trusted-types-sink', 'trusted-types-sink'];
        yield 'firefox self' => ['self', 'self'];
        yield 'old firefox data' => ['data', 'data:'];
        yield 'old firefox blob' => ['BLOB', 'blob:'];
        yield 'data url' => ['data:image/svg+xml;utf8,<svg/>', 'data:'];
        yield 'blob url' => ['blob:https://www.example.com/abc', 'blob:'];
        yield 'https url' => ['https://cdn.example.net:443/x.js?y=1', 'https://cdn.example.net'];
        yield 'websocket' => ['wss://live.example.net:9443/socket', 'wss://live.example.net:9443'];
        yield 'extension' => ['chrome-extension://abc/x.js', 'chrome-extension:'];
        yield 'bare host' => ['CDN.example.net', 'cdn.example.net'];
    }

    #[DataProvider('blockedValues')]
    public function test_blocked_url_normalisation(string $raw, ?string $expected): void
    {
        $reports = $this->normalizer()->normalize(['csp-report' => [
            'document-uri' => 'https://www.example.com/',
            'violated-directive' => 'script-src',
            'blocked-uri' => $raw,
        ]], null);

        $this->assertCount(1, $reports);
        $this->assertSame($expected, $reports[0]->blockedUrl);
    }

    public function test_blocked_url_mode_url_keeps_the_path(): void
    {
        $normalizer = new ReportNormalizer(new UrlSanitizer, self::TYPES, blockedUrlMode: 'url');

        $reports = $normalizer->normalize(['csp-report' => ['blocked-uri' => 'https://cdn.example.net/lib/x.js?v=1']], null);

        $this->assertSame('https://cdn.example.net/lib/x.js', $reports[0]->blockedUrl);
    }

    public function test_legacy_fields_and_user_agent(): void
    {
        $reports = $this->normalizer()->normalize(['csp-report' => [
            'document-uri' => 'https://www.example.com/p?secret=1',
            'violated-directive' => "Script-Src-Elem 'self' https://cdn.example.net",
            'disposition' => 'report',
            'source-file' => 'https://www.example.com/app.js?v=3',
            'line-number' => 10,
            'column-number' => '4',
            'status-code' => 200,
            'script-sample' => str_repeat('x', 300),
        ]], 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0');

        $report = $reports[0];
        $this->assertSame(NormalizedReport::FORMAT_REPORT_URI, $report->format);
        $this->assertSame('https://www.example.com/p', $report->documentUrl);
        $this->assertSame('script-src-elem', $report->effectiveDirective);
        $this->assertSame('report', $report->disposition);
        $this->assertSame('https://www.example.com/app.js', $report->sourceFile);
        $this->assertSame(10, $report->lineNumber);
        $this->assertSame(4, $report->columnNumber);
        $this->assertSame('Firefox', $report->userAgentFamily);
        $this->assertSame(100, strlen((string) $report->sample));
    }

    public function test_bad_field_types_are_ignored(): void
    {
        $reports = $this->normalizer()->normalize(['csp-report' => [
            'document-uri' => ['not', 'a', 'string'],
            'effective-directive' => '<script>',
            'line-number' => -5,
            'column-number' => 'abc',
            'disposition' => 'maybe',
        ]], null);

        $report = $reports[0];
        $this->assertNull($report->documentUrl);
        $this->assertNull($report->effectiveDirective);
        $this->assertNull($report->lineNumber);
        $this->assertNull($report->columnNumber);
        $this->assertNull($report->disposition);
    }

    public function test_samples_can_be_disabled(): void
    {
        $normalizer = new ReportNormalizer(new UrlSanitizer, self::TYPES, storeSample: false);

        $reports = $normalizer->normalize(['csp-report' => ['blocked-uri' => 'inline', 'script-sample' => 'alert(1)']], null);

        $this->assertNull($reports[0]->sample);
    }

    public function test_reporting_api_user_agent_falls_back_to_the_request(): void
    {
        $reports = $this->normalizer()->normalize([
            ['type' => 'csp-violation', 'url' => 'https://www.example.com/', 'body' => ['blockedURL' => 'eval', 'effectiveDirective' => 'script-src']],
        ], 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15');

        $this->assertSame('Safari', $reports[0]->userAgentFamily);
        $this->assertSame('https://www.example.com/', $reports[0]->documentUrl);
    }

    public function test_a_single_reporting_api_object_is_accepted(): void
    {
        $reports = $this->normalizer()->normalize(['type' => 'crash', 'url' => 'https://www.example.com/', 'body' => ['reason' => 'unresponsive']], null);

        $this->assertCount(1, $reports);
        $this->assertSame('unresponsive', $reports[0]->subtype);
    }

    public function test_unaccepted_types_are_dropped(): void
    {
        $normalizer = new ReportNormalizer(new UrlSanitizer, ['deprecation']);

        $this->assertSame([], $normalizer->normalize(['csp-report' => ['blocked-uri' => 'inline']], null));
        $this->assertSame([], $normalizer->normalize([['type' => 'crash', 'body' => []]], null));
        $this->assertCount(1, $normalizer->normalize([['type' => 'Deprecation', 'body' => ['id' => 'X']]], null));
    }

    public function test_body_storage_and_sanitising(): void
    {
        $reports = $this->normalizer()->normalize([[
            'type' => 'network-error',
            'url' => 'https://www.example.com/api?x=1',
            'body' => [
                'type' => 'http.error',
                'status_code' => 503,
                'referrer' => 'https://www.example.com/list?q=private#f',
                'nested' => ['documentURL' => 'https://www.example.com/n?y=2'],
            ],
        ]], null);

        $report = $reports[0];
        $this->assertSame('http.error', $report->subtype);
        $this->assertSame(503, $report->statusCode);
        $this->assertSame([
            'type' => 'http.error',
            'status_code' => 503,
            'referrer' => 'https://www.example.com/list',
            'nested' => ['documentURL' => 'https://www.example.com/n'],
        ], $report->body);

        $withoutBody = new ReportNormalizer(new UrlSanitizer, self::TYPES, storeBody: false);
        $this->assertNull($withoutBody->normalize([['type' => 'crash', 'body' => ['reason' => 'oom']]], null)[0]->body);
    }

    public function test_oversized_bodies_are_not_stored(): void
    {
        $reports = $this->normalizer()->normalize([[
            'type' => 'deprecation',
            'body' => ['id' => 'X', 'message' => str_repeat('m', 9000)],
        ]], null);

        $this->assertNull($reports[0]->body);
        $this->assertSame('X', $reports[0]->subtype);
    }

    public function test_unknown_payloads_are_rejected(): void
    {
        $this->expectException(InvalidReportException::class);

        $this->normalizer()->normalize(['foo' => 'bar'], null);
    }

    public function test_fingerprint_ignores_user_agent_and_sample(): void
    {
        $a = new NormalizedReport('csp-violation', NormalizedReport::FORMAT_REPORT_URI, 'https://www.example.com/', 'inline', 'script-src', userAgentFamily: 'Chrome', sample: 'a()');
        $b = new NormalizedReport('csp-violation', NormalizedReport::FORMAT_REPORTING_API, 'https://www.example.com/', 'inline', 'script-src', userAgentFamily: 'Firefox', sample: 'b()');
        $c = new NormalizedReport('csp-violation', NormalizedReport::FORMAT_REPORT_URI, 'https://www.example.com/', 'inline', 'style-src');

        $this->assertSame($a->fingerprint(), $b->fingerprint());
        $this->assertNotSame($a->fingerprint(), $c->fingerprint());
        $this->assertSame(64, strlen($a->fingerprint()));
    }

    private function normalizer(): ReportNormalizer
    {
        return new ReportNormalizer(new UrlSanitizer, self::TYPES);
    }
}
