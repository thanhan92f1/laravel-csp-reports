<?php

namespace LaravelCspReports\Analysis;

final readonly class Suggestion
{
    /**
     * @param  string  $blocked  Normalised blocked URL as stored.
     * @param  string|null  $source  CSP source expression to consider, or null when no safe automatic source exists.
     * @param  bool  $risky  True when a human must decide; risky sources never appear in draft lines.
     */
    public function __construct(
        public string $blocked,
        public ?string $source,
        public int $occurrences,
        public int $pages,
        public ?string $note = null,
        public bool $risky = false,
    ) {}
}
