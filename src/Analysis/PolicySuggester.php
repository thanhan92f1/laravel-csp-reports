<?php

namespace LaravelCspReports\Analysis;

/**
 * Turns aggregated CSP violations into draft source-expression additions,
 * grouped by directive. The output is advice for a human: it is never
 * applied to a policy, and risky or non-automatable cases only get a note.
 */
final class PolicySuggester
{
    /**
     * Schemes that are dangerous in script-like directives.
     */
    private const SCRIPT_LIKE = ['script-src', 'script-src-elem', 'script-src-attr', 'default-src', 'object-src', 'worker-src'];

    /**
     * @param  iterable<array{directive: string, blocked: string, occurrences: int, pages: int}>  $rows
     * @return array<string, list<Suggestion>> directive => suggestions, most frequent first
     */
    public function suggest(iterable $rows, int $minOccurrences = 1): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            if ($row['occurrences'] < $minOccurrences || $row['directive'] === '' || $row['blocked'] === '') {
                continue;
            }

            $suggestion = $this->classify($row['directive'], $row['blocked'], $row['occurrences'], $row['pages']);
            $key = $suggestion->source ?? $suggestion->blocked;
            $existing = $grouped[$row['directive']][$key] ?? null;

            if ($existing !== null) {
                $suggestion = new Suggestion(
                    $suggestion->blocked,
                    $suggestion->source,
                    $existing->occurrences + $suggestion->occurrences,
                    $existing->pages + $suggestion->pages,
                    $suggestion->note,
                    $suggestion->risky,
                );
            }

            $grouped[$row['directive']][$key] = $suggestion;
        }

        ksort($grouped);
        $result = [];

        foreach ($grouped as $directive => $suggestions) {
            $list = array_values($suggestions);
            usort($list, fn (Suggestion $a, Suggestion $b) => [$b->occurrences, $a->blocked] <=> [$a->occurrences, $b->blocked]);
            $result[$directive] = $list;
        }

        return $result;
    }

    /**
     * Render the "copy by hand" directive lines: only concrete sources.
     *
     * @param  array<string, list<Suggestion>>  $suggestions
     * @return list<string>
     */
    public function draftLines(array $suggestions): array
    {
        $lines = [];

        foreach ($suggestions as $directive => $list) {
            $sources = [];

            foreach ($list as $suggestion) {
                if ($suggestion->source !== null && ! $suggestion->risky) {
                    $sources[] = $suggestion->source;
                }
            }

            if ($sources !== []) {
                $lines[] = $directive.' '.implode(' ', array_unique($sources)).';';
            }
        }

        return $lines;
    }

    private function classify(string $directive, string $blocked, int $occurrences, int $pages): Suggestion
    {
        $scriptLike = in_array($directive, self::SCRIPT_LIKE, true);
        $make = fn (?string $source, ?string $note = null, bool $risky = false) => new Suggestion($blocked, $source, $occurrences, $pages, $note, $risky);

        return match (true) {
            $blocked === 'inline' => $make(null, str_ends_with($directive, '-attr')
                ? "Inline attribute blocked: move it to a file, or use 'unsafe-hashes' with a 'sha256-...' hash."
                : "Inline code blocked: add a 'nonce-...' or 'sha256-...' source. Avoid 'unsafe-inline'.", true),
            $blocked === 'eval' => $make(null, "eval()/new Function() blocked: refactor the code. 'unsafe-eval' would allow it but weakens the policy.", true),
            $blocked === 'wasm-eval' => $make("'wasm-unsafe-eval'", 'Allows WebAssembly compilation only.'),
            $blocked === 'self' => $make("'self'"),
            str_starts_with($blocked, 'trusted-types-') => $make(null, 'Trusted Types violation: fix the sink or add the policy name to the trusted-types directive.', true),
            preg_match('#^(https?|wss?)://[^/]+$#', $blocked) === 1 => $make($blocked),
            preg_match('#^(https?|wss?)://#', $blocked) === 1 => $make($blocked, 'Path-specific source; consider allowing the whole origin only if you trust it.'),
            in_array($blocked, ['data:', 'blob:'], true) => $scriptLike
                ? $make($blocked, "{$blocked} in {$directive} lets attackers inject code. Do not add it unless you are certain.", true)
                : $make($blocked),
            str_ends_with($blocked, ':') => $make($blocked, 'Unusual scheme: check where it comes from before allowing it.', true),
            default => $make(null, 'Could not classify this blocked value; review manually.', true),
        };
    }
}
