<?php

namespace LaravelCspReports;

/**
 * One browser report reduced to the package's common schema.
 */
final readonly class NormalizedReport
{
    public const FORMAT_REPORT_URI = 'report-uri';

    public const FORMAT_REPORTING_API = 'reporting-api';

    /**
     * @param  array<mixed>|null  $body  Sanitised body of non-CSP reports.
     */
    public function __construct(
        public string $type,
        public string $format,
        public ?string $documentUrl = null,
        public ?string $blockedUrl = null,
        public ?string $effectiveDirective = null,
        public ?string $disposition = null,
        public ?string $sourceFile = null,
        public ?int $lineNumber = null,
        public ?int $columnNumber = null,
        public ?int $statusCode = null,
        public ?string $subtype = null,
        public ?string $userAgentFamily = null,
        public ?string $sample = null,
        public ?array $body = null,
    ) {}

    /**
     * Stable identifier of "the same problem": reports that only differ in
     * user agent, sample or body are counted as one.
     */
    public function fingerprint(): string
    {
        return hash('sha256', implode("\x1f", [
            $this->type,
            $this->documentUrl ?? '',
            $this->blockedUrl ?? '',
            $this->effectiveDirective ?? '',
            $this->disposition ?? '',
            $this->sourceFile ?? '',
            (string) ($this->lineNumber ?? ''),
            (string) ($this->columnNumber ?? ''),
            $this->subtype ?? '',
        ]));
    }

    /**
     * @return array{type: string, format: string, document_url: ?string, blocked_url: ?string, effective_directive: ?string, disposition: ?string, source_file: ?string, line_number: ?int, column_number: ?int, status_code: ?int, subtype: ?string, user_agent_family: ?string, sample: ?string, body: array<mixed>|null}
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'format' => $this->format,
            'document_url' => $this->documentUrl,
            'blocked_url' => $this->blockedUrl,
            'effective_directive' => $this->effectiveDirective,
            'disposition' => $this->disposition,
            'source_file' => $this->sourceFile,
            'line_number' => $this->lineNumber,
            'column_number' => $this->columnNumber,
            'status_code' => $this->statusCode,
            'subtype' => $this->subtype,
            'user_agent_family' => $this->userAgentFamily,
            'sample' => $this->sample,
            'body' => $this->body,
        ];
    }
}
