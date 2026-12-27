<?php

namespace LaravelCspReports\Support;

/**
 * Edits an existing Content-Security-Policy header value. This is not a
 * policy builder: it only appends reporting directives that are missing,
 * so it can sit next to any package or hand-written policy.
 */
final class CspHeader
{
    /**
     * Append "report-uri" and/or "report-to" to every policy in a header
     * value (policies are comma separated) unless the policy already has
     * that directive.
     */
    public static function withReporting(string $header, ?string $reportUri, ?string $reportToGroup): string
    {
        $policies = [];

        foreach (explode(',', $header) as $policy) {
            $policy = rtrim(trim($policy), "; \t");
            $names = self::directiveNames($policy);
            $additions = [];

            if ($reportUri !== null && $reportUri !== '' && ! in_array('report-uri', $names, true)) {
                $additions[] = 'report-uri '.self::encodeUrl($reportUri);
            }

            if ($reportToGroup !== null && $reportToGroup !== '' && ! in_array('report-to', $names, true)) {
                $additions[] = 'report-to '.$reportToGroup;
            }

            $policies[] = implode('; ', array_filter([$policy, ...$additions], fn (string $part) => $part !== ''));
        }

        return implode(', ', array_filter($policies, fn (string $policy) => $policy !== ''));
    }

    /**
     * Lower-cased directive names of one policy, in order.
     *
     * @return list<string>
     */
    public static function directiveNames(string $policy): array
    {
        $names = [];

        foreach (explode(';', $policy) as $directive) {
            $directive = trim($directive);

            if ($directive !== '') {
                $parts = preg_split('/\s+/', $directive, 2);
                $names[] = strtolower(is_array($parts) ? $parts[0] : $directive);
            }
        }

        return $names;
    }

    /**
     * Add endpoints to a Reporting-Endpoints header value (a structured
     * field dictionary). Existing members with the same name are kept.
     *
     * @param  array<string, string>  $endpoints  name => URL
     */
    public static function mergeReportingEndpoints(?string $existing, array $endpoints): string
    {
        $existing = trim((string) $existing);
        preg_match_all('/(?:^|,)\s*([a-z*][a-z0-9_\-.*]*)\s*=/', $existing, $matches);
        $known = $matches[1];
        $members = $existing === '' ? [] : [$existing];

        foreach ($endpoints as $name => $url) {
            if (! in_array($name, $known, true)) {
                $members[] = $name.'="'.addcslashes($url, '"\\').'"';
                $known[] = $name;
            }
        }

        return implode(', ', $members);
    }

    /**
     * Characters that would end a directive or policy must not appear raw.
     */
    private static function encodeUrl(string $url): string
    {
        return strtr($url, [';' => '%3B', ',' => '%2C', ' ' => '%20']);
    }
}
