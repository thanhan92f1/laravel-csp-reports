<?php

namespace LaravelCspReports\Support;

use Illuminate\Contracts\Config\Repository;
use LaravelCspReports\NormalizedReport;

/**
 * Turns decoded report payloads (legacy report-uri or Reporting API) into
 * NormalizedReport objects.
 */
final class ReportNormalizer
{
    /**
     * Values of blockedURL / blocked-uri that are keywords rather than URLs.
     * Old Firefox versions send "data" and "blob" without a colon.
     */
    private const BLOCKED_KEYWORDS = [
        'inline' => 'inline',
        'eval' => 'eval',
        'wasm-eval' => 'wasm-eval',
        'trusted-types-policy' => 'trusted-types-policy',
        'trusted-types-sink' => 'trusted-types-sink',
        'self' => 'self',
        'data' => 'data:',
        'blob' => 'blob:',
    ];

    private const HIERARCHICAL_SCHEMES = ['http', 'https', 'ws', 'wss'];

    private const MAX_BODY_BYTES = 8192;

    /**
     * @param  list<string>  $acceptedTypes
     */
    public function __construct(
        private readonly UrlSanitizer $urls,
        private readonly array $acceptedTypes,
        private readonly bool $storeSample = true,
        private readonly bool $storeBody = true,
        private readonly int $maxSampleLength = 100,
        private readonly string $blockedUrlMode = 'origin',
    ) {}

    public static function fromConfig(Repository $config): self
    {
        return new self(
            new UrlSanitizer((bool) $config->get('csp-reports.privacy.strip_query', true)),
            array_map('strtolower', Field::stringList($config->get('csp-reports.types'))),
            (bool) $config->get('csp-reports.privacy.store_sample', true),
            (bool) $config->get('csp-reports.privacy.store_body', true),
            max(0, self::intValue($config->get('csp-reports.privacy.max_sample_length'), 100)),
            $config->get('csp-reports.blocked_url') === 'url' ? 'url' : 'origin',
        );
    }

    /**
     * @param  array<mixed>  $payload  Decoded JSON request body.
     * @return list<NormalizedReport>
     *
     * @throws InvalidReportException when the payload has neither shape.
     */
    public function normalize(array $payload, ?string $requestUserAgent, int $maxReports = 50): array
    {
        if (array_key_exists('csp-report', $payload)) {
            $report = $payload['csp-report'];

            if (! is_array($report)) {
                throw new InvalidReportException('"csp-report" must be an object.');
            }

            return $this->accepts('csp-violation') ? [$this->legacy($report, $requestUserAgent)] : [];
        }

        if (array_is_list($payload)) {
            $reports = [];

            foreach (array_slice($payload, 0, max(0, $maxReports)) as $entry) {
                if (is_array($entry) && ($report = $this->reportingApi($entry, $requestUserAgent)) !== null) {
                    $reports[] = $report;
                }
            }

            return $reports;
        }

        if (isset($payload['type'], $payload['body'])) {
            $report = $this->reportingApi($payload, $requestUserAgent);

            return $report === null ? [] : [$report];
        }

        throw new InvalidReportException('Payload is neither a CSP report nor a Reporting API batch.');
    }

    /**
     * CSP level 2/3 "report-uri" format: {"csp-report": {...}}.
     *
     * @param  array<mixed>  $report
     */
    private function legacy(array $report, ?string $userAgent): NormalizedReport
    {
        return new NormalizedReport(
            type: 'csp-violation',
            format: NormalizedReport::FORMAT_REPORT_URI,
            documentUrl: $this->urls->url(Field::string($report, 'document-uri', 'documentURL')),
            blockedUrl: $this->blocked(Field::string($report, 'blocked-uri', 'blockedURL')),
            effectiveDirective: $this->directive(
                Field::string($report, 'effective-directive', 'effectiveDirective', 'violated-directive')
            ),
            disposition: $this->disposition(Field::string($report, 'disposition')),
            sourceFile: $this->urls->url(Field::string($report, 'source-file', 'sourceFile')),
            lineNumber: Field::int($report, 'line-number', 'lineNumber'),
            columnNumber: Field::int($report, 'column-number', 'columnNumber'),
            statusCode: Field::int($report, 'status-code', 'statusCode'),
            userAgentFamily: UserAgentFamily::detect($userAgent),
            sample: $this->sample(Field::string($report, 'script-sample', 'sample')),
        );
    }

    /**
     * Reporting API format: {"type": "...", "url": "...", "body": {...}}.
     *
     * @param  array<mixed>  $entry
     */
    private function reportingApi(array $entry, ?string $requestUserAgent): ?NormalizedReport
    {
        $type = Field::string($entry, 'type');

        if ($type === null || ! $this->accepts($type = strtolower($type))) {
            return null;
        }

        $body = Field::array($entry, 'body') ?? [];
        $userAgent = UserAgentFamily::detect(Field::string($entry, 'user_agent') ?? $requestUserAgent);
        $documentUrl = $this->urls->url(Field::string($body, 'documentURL') ?? Field::string($entry, 'url'));

        if ($type === 'csp-violation') {
            return new NormalizedReport(
                type: $type,
                format: NormalizedReport::FORMAT_REPORTING_API,
                documentUrl: $documentUrl,
                blockedUrl: $this->blocked(Field::string($body, 'blockedURL')),
                effectiveDirective: $this->directive(Field::string($body, 'effectiveDirective')),
                disposition: $this->disposition(Field::string($body, 'disposition')),
                sourceFile: $this->urls->url(Field::string($body, 'sourceFile')),
                lineNumber: Field::int($body, 'lineNumber'),
                columnNumber: Field::int($body, 'columnNumber'),
                statusCode: Field::int($body, 'statusCode'),
                userAgentFamily: $userAgent,
                sample: $this->sample(Field::string($body, 'sample')),
            );
        }

        return new NormalizedReport(
            type: $type,
            format: NormalizedReport::FORMAT_REPORTING_API,
            documentUrl: $documentUrl,
            blockedUrl: $this->blocked(Field::string($body, 'blockedURL')),
            disposition: $this->disposition(Field::string($body, 'disposition')),
            sourceFile: $this->urls->url(Field::string($body, 'sourceFile')),
            lineNumber: Field::int($body, 'lineNumber'),
            columnNumber: Field::int($body, 'columnNumber'),
            statusCode: Field::int($body, 'statusCode', 'status_code'),
            subtype: Field::truncate($this->subtype($type, $body), 128),
            userAgentFamily: $userAgent,
            body: $this->body($body),
        );
    }

    /**
     * The value that best describes "what kind of" non-CSP report this is.
     *
     * @param  array<mixed>  $body
     */
    private function subtype(string $type, array $body): ?string
    {
        return match ($type) {
            'deprecation', 'intervention' => Field::string($body, 'id'),
            'crash' => Field::string($body, 'reason'),
            default => Field::string($body, 'type'),
        };
    }

    private function blocked(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $keyword = self::BLOCKED_KEYWORDS[strtolower($raw)] ?? null;

        if ($keyword !== null) {
            return $keyword;
        }

        $scheme = UrlSanitizer::scheme($raw);

        if ($scheme === null) {
            return Field::truncate(strtolower($raw), 512);
        }

        if (in_array($scheme, self::HIERARCHICAL_SCHEMES, true)) {
            $value = $this->blockedUrlMode === 'url' ? $this->urls->url($raw) : $this->urls->origin($raw);

            return Field::truncate($value, 512);
        }

        return $scheme.':';
    }

    /**
     * Legacy reports may carry the whole directive ("script-src 'self'") in
     * violated-directive; only the directive name is kept.
     */
    private function directive(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $parts = preg_split('/\s+/', $raw, 2);
        $name = strtolower(is_array($parts) ? $parts[0] : $raw);

        return preg_match('/^[a-z][a-z0-9\-]{0,63}$/', $name) === 1 ? $name : null;
    }

    private function disposition(?string $raw): ?string
    {
        return match ($raw === null ? null : strtolower($raw)) {
            'enforce' => 'enforce',
            'report', 'reporting' => 'report',
            default => null,
        };
    }

    private function sample(?string $raw): ?string
    {
        if (! $this->storeSample || $this->maxSampleLength === 0) {
            return null;
        }

        return Field::truncate($raw, min($this->maxSampleLength, 255));
    }

    /**
     * @param  array<mixed>  $body
     * @return array<mixed>|null
     */
    private function body(array $body): ?array
    {
        if (! $this->storeBody || $body === []) {
            return null;
        }

        $clean = $this->sanitizeBody($body, 0);
        $encoded = json_encode($clean);

        return $encoded === false || strlen($encoded) > self::MAX_BODY_BYTES ? null : $clean;
    }

    /**
     * Run every string under a URL-like key through the URL sanitiser.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sanitizeBody(array $data, int $depth): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                if ($depth < 4) {
                    $clean[$key] = $this->sanitizeBody($value, $depth + 1);
                }

                continue;
            }

            if (is_string($value) && is_string($key) && preg_match('/(url|uri|referrer|sourcefile)$/i', $key) === 1) {
                $value = $this->urls->url($value);
            }

            $clean[$key] = $value;
        }

        return $clean;
    }

    private function accepts(string $type): bool
    {
        return in_array($type, $this->acceptedTypes, true);
    }

    private static function intValue(mixed $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
