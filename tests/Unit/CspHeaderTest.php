<?php

namespace LaravelCspReports\Tests\Unit;

use LaravelCspReports\Support\CspHeader;
use PHPUnit\Framework\TestCase;

class CspHeaderTest extends TestCase
{
    private const URI = 'https://app.example.com/csp-reports';

    public function test_appends_missing_directives(): void
    {
        $this->assertSame(
            "default-src 'self'; report-uri https://app.example.com/csp-reports; report-to csp-endpoint",
            CspHeader::withReporting("default-src 'self'", self::URI, 'csp-endpoint'),
        );
    }

    public function test_trailing_semicolons_and_whitespace_are_tidied(): void
    {
        $this->assertSame(
            "default-src 'self'; img-src *; report-to g",
            CspHeader::withReporting("  default-src 'self'; img-src * ;;  ", null, 'g'),
        );
    }

    public function test_existing_directives_are_left_alone_case_insensitively(): void
    {
        $header = "script-src 'self'; REPORT-URI /old; Report-To old";

        $this->assertSame($header, CspHeader::withReporting($header, self::URI, 'csp-endpoint'));
    }

    public function test_each_policy_in_a_list_is_edited(): void
    {
        $this->assertSame(
            "default-src 'self'; report-to g, img-src 'none'; report-to g",
            CspHeader::withReporting("default-src 'self', img-src 'none'", null, 'g'),
        );
    }

    public function test_empty_header_gets_only_reporting(): void
    {
        $this->assertSame('report-uri /r', CspHeader::withReporting('', '/r', null));
    }

    public function test_separators_in_the_endpoint_are_encoded(): void
    {
        $this->assertSame(
            "default-src 'self'; report-uri https://app.example.com/r%3Bx%2Cy%20z",
            CspHeader::withReporting("default-src 'self'", 'https://app.example.com/r;x,y z', null),
        );
    }

    public function test_directive_names(): void
    {
        $this->assertSame(['default-src', 'script-src', 'upgrade-insecure-requests'], CspHeader::directiveNames("Default-Src 'self'; script-src\t'none' ; upgrade-insecure-requests;"));
    }

    public function test_merge_reporting_endpoints(): void
    {
        $this->assertSame('a="https://r.example.com/1"', CspHeader::mergeReportingEndpoints(null, ['a' => 'https://r.example.com/1']));
        $this->assertSame(
            'default="https://other.example.org/", a="https://r.example.com/1"',
            CspHeader::mergeReportingEndpoints('default="https://other.example.org/"', ['a' => 'https://r.example.com/1', 'default' => 'https://r.example.com/1']),
        );
        $this->assertSame('a="https://r.example.com/\"q\""', CspHeader::mergeReportingEndpoints('', ['a' => 'https://r.example.com/"q"']));
    }
}
