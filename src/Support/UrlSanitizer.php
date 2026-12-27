<?php

namespace LaravelCspReports\Support;

/**
 * Reduces URLs found in reports to the parts that are useful for analysis.
 *
 * User info and fragments are always removed, query strings are removed
 * unless explicitly kept, and opaque URLs (data:, blob:, javascript:) are
 * reduced to their scheme so that payloads are never stored.
 */
final class UrlSanitizer
{
    private const DEFAULT_PORTS = [
        'http' => 80,
        'https' => 443,
        'ws' => 80,
        'wss' => 443,
    ];

    public function __construct(
        private readonly bool $stripQuery = true,
        private readonly int $maxLength = 2048,
    ) {}

    public function stripsQuery(): bool
    {
        return $this->stripQuery;
    }

    /**
     * Sanitise a URL while keeping its path.
     */
    public function url(?string $raw): ?string
    {
        $raw = $raw === null ? '' : trim($raw);

        if ($raw === '') {
            return null;
        }

        $scheme = self::scheme($raw);

        if ($scheme === null) {
            // Relative reference or a bare keyword: drop fragment and query.
            return Field::truncate($this->dropQuery($raw), $this->maxLength);
        }

        $parts = parse_url($raw);

        if ($parts === false || ! isset($parts['host']) || $parts['host'] === '') {
            if ($scheme === 'about') {
                return Field::truncate($this->dropQuery($raw), $this->maxLength);
            }

            return $scheme.':';
        }

        $url = $scheme.'://'.strtolower($parts['host']).$this->port($scheme, $parts['port'] ?? null);
        $url .= $parts['path'] ?? '';

        if (! $this->stripQuery && isset($parts['query']) && $parts['query'] !== '') {
            $url .= '?'.$parts['query'];
        }

        return Field::truncate($url, $this->maxLength);
    }

    /**
     * Reduce a hierarchical URL to its origin (scheme://host[:port]).
     * Opaque URLs are reduced to "scheme:".
     */
    public function origin(?string $raw): ?string
    {
        $raw = $raw === null ? '' : trim($raw);

        if ($raw === '') {
            return null;
        }

        $scheme = self::scheme($raw);

        if ($scheme === null) {
            return null;
        }

        $parts = parse_url($raw);

        if ($parts === false || ! isset($parts['host']) || $parts['host'] === '') {
            return $scheme.':';
        }

        return Field::truncate(
            $scheme.'://'.strtolower($parts['host']).$this->port($scheme, $parts['port'] ?? null),
            $this->maxLength,
        );
    }

    /**
     * Return the host of a URL, lower-cased, without brackets for IPv6.
     */
    public static function host(?string $url): ?string
    {
        if ($url === null || self::scheme($url) === null) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        return strtolower(trim($host, '[]'));
    }

    /**
     * Return the lower-cased scheme of an absolute URL, or null.
     */
    public static function scheme(string $raw): ?string
    {
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', trim($raw), $matches) !== 1) {
            return null;
        }

        return strtolower($matches[1]);
    }

    private function port(string $scheme, ?int $port): string
    {
        if ($port === null || (self::DEFAULT_PORTS[$scheme] ?? null) === $port) {
            return '';
        }

        return ':'.$port;
    }

    private function dropQuery(string $raw): string
    {
        $raw = explode('#', $raw, 2)[0];

        return $this->stripQuery ? explode('?', $raw, 2)[0] : $raw;
    }
}
