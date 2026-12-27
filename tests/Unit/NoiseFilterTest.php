<?php

namespace LaravelCspReports\Tests\Unit;

use InvalidArgumentException;
use LaravelCspReports\NormalizedReport;
use LaravelCspReports\Support\NoiseFilter;
use PHPUnit\Framework\TestCase;

class NoiseFilterTest extends TestCase
{
    public function test_extension_schemes_in_any_url_field_are_noise(): void
    {
        $filter = new NoiseFilter(schemes: ['chrome-extension', 'moz-extension', 'safari-web-extension']);

        $this->assertTrue($filter->isNoise($this->report(blocked: 'chrome-extension:')));
        $this->assertTrue($filter->isNoise($this->report(source: 'moz-extension://id/content.js')));
        $this->assertTrue($filter->isNoise($this->report(document: 'safari-web-extension://id/popup.html')));
        $this->assertFalse($filter->isNoise($this->report(blocked: 'https://cdn.example.net')));
        $this->assertFalse($filter->isNoise($this->report(blocked: 'inline')));
    }

    public function test_patterns_match_normalised_fields(): void
    {
        $filter = new NoiseFilter(patterns: ['/^https:\/\/tracker\./', '/__gCrWeb/']);

        $this->assertTrue($filter->isNoise($this->report(blocked: 'https://tracker.example.net')));
        $this->assertTrue($filter->isNoise($this->report(sample: 'window.__gCrWeb.x')));
        $this->assertFalse($filter->isNoise($this->report(blocked: 'https://cdn.example.net')));
    }

    public function test_invalid_patterns_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new NoiseFilter(patterns: ['/unclosed(']);
    }

    public function test_types_can_be_ignored(): void
    {
        $filter = new NoiseFilter(types: ['deprecation']);

        $this->assertTrue($filter->isNoise(new NormalizedReport('deprecation', NormalizedReport::FORMAT_REPORTING_API)));
        $this->assertFalse($filter->isNoise($this->report()));
    }

    public function test_allowed_document_hosts(): void
    {
        $filter = new NoiseFilter(allowedHosts: ['example.com', '*.example.com']);

        $this->assertFalse($filter->isNoise($this->report(document: 'https://example.com/')));
        $this->assertFalse($filter->isNoise($this->report(document: 'https://shop.example.com/cart')));
        $this->assertTrue($filter->isNoise($this->report(document: 'https://badexample.com/')));
        $this->assertTrue($filter->isNoise($this->report(document: 'https://www.example.net/')));
        $this->assertTrue($filter->isNoise($this->report(document: null)));
    }

    private function report(
        ?string $blocked = null,
        ?string $source = null,
        ?string $document = 'https://www.example.com/',
        ?string $sample = null,
    ): NormalizedReport {
        return new NormalizedReport(
            type: 'csp-violation',
            format: NormalizedReport::FORMAT_REPORTING_API,
            documentUrl: $document,
            blockedUrl: $blocked,
            effectiveDirective: 'script-src-elem',
            sourceFile: $source,
            sample: $sample,
        );
    }
}
