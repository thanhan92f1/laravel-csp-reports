<?php

namespace LaravelCspReports\Support;

use Illuminate\Contracts\Config\Repository;
use InvalidArgumentException;
use LaravelCspReports\NormalizedReport;

/**
 * Decides whether a report is noise (browser extensions, unrelated hosts,
 * user-configured patterns) and should be dropped before storage.
 */
final class NoiseFilter
{
    /**
     * @param  list<string>  $schemes
     * @param  list<string>  $patterns
     * @param  list<string>  $types
     * @param  list<string>  $allowedHosts
     */
    public function __construct(
        private readonly array $schemes = [],
        private readonly array $patterns = [],
        private readonly array $types = [],
        private readonly array $allowedHosts = [],
    ) {
        foreach ($this->patterns as $pattern) {
            if (@preg_match($pattern, '') === false) {
                throw new InvalidArgumentException("Invalid csp-reports ignore pattern: {$pattern}");
            }
        }
    }

    public static function fromConfig(Repository $config): self
    {
        return new self(
            array_map('strtolower', Field::stringList($config->get('csp-reports.ignore.schemes'))),
            Field::stringList($config->get('csp-reports.ignore.patterns')),
            array_map('strtolower', Field::stringList($config->get('csp-reports.ignore.types'))),
            array_map('strtolower', Field::stringList($config->get('csp-reports.allowed_document_hosts'))),
        );
    }

    public function isNoise(NormalizedReport $report): bool
    {
        if (in_array($report->type, $this->types, true)) {
            return true;
        }

        foreach ([$report->blockedUrl, $report->sourceFile, $report->documentUrl] as $url) {
            if ($url !== null && in_array(UrlSanitizer::scheme($url), $this->schemes, true)) {
                return true;
            }
        }

        if ($this->allowedHosts !== [] && ! $this->hostAllowed(UrlSanitizer::host($report->documentUrl))) {
            return true;
        }

        $subjects = array_filter([
            $report->blockedUrl,
            $report->sourceFile,
            $report->documentUrl,
            $report->sample,
            $report->subtype,
        ], fn (?string $value) => $value !== null);

        foreach ($this->patterns as $pattern) {
            foreach ($subjects as $subject) {
                if (preg_match($pattern, $subject) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    private function hostAllowed(?string $host): bool
    {
        if ($host === null) {
            return false;
        }

        foreach ($this->allowedHosts as $allowed) {
            if ($allowed === $host) {
                return true;
            }

            if (str_starts_with($allowed, '*.') && str_ends_with($host, substr($allowed, 1))) {
                return true;
            }
        }

        return false;
    }
}
