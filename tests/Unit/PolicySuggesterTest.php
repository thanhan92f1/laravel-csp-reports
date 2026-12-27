<?php

namespace LaravelCspReports\Tests\Unit;

use LaravelCspReports\Analysis\PolicySuggester;
use PHPUnit\Framework\TestCase;

class PolicySuggesterTest extends TestCase
{
    public function test_groups_by_directive_and_orders_by_occurrences(): void
    {
        $suggestions = (new PolicySuggester)->suggest([
            $this->row('script-src-elem', 'https://cdn.example.net', 5, 2),
            $this->row('script-src-elem', 'https://static.example.org', 50, 9),
            $this->row('img-src', 'data:', 3, 1),
            $this->row('connect-src', 'wss://live.example.net', 7, 1),
        ]);

        $this->assertSame(['connect-src', 'img-src', 'script-src-elem'], array_keys($suggestions));
        $this->assertSame('https://static.example.org', $suggestions['script-src-elem'][0]->source);
        $this->assertSame('https://cdn.example.net', $suggestions['script-src-elem'][1]->source);
        $this->assertSame('data:', $suggestions['img-src'][0]->source);
        $this->assertFalse($suggestions['img-src'][0]->risky);
    }

    public function test_risky_values_get_notes_and_no_draft_source(): void
    {
        $suggester = new PolicySuggester;
        $suggestions = $suggester->suggest([
            $this->row('script-src', 'inline', 10, 3),
            $this->row('script-src', 'eval', 4, 1),
            $this->row('script-src', 'data:', 2, 1),
            $this->row('script-src-attr', 'inline', 2, 1),
            $this->row('require-trusted-types-for', 'trusted-types-sink', 1, 1),
            $this->row('script-src', 'wasm-eval', 1, 1),
            $this->row('frame-src', 'weird-scheme:', 1, 1),
        ]);

        [$inline, $eval, $data, $wasm] = $suggestions['script-src'];
        $this->assertNull($inline->source);
        $this->assertTrue($inline->risky);
        $this->assertStringContainsString("'nonce-...'", (string) $inline->note);
        $this->assertNull($eval->source);
        $this->assertStringContainsString("'unsafe-eval'", (string) $eval->note);
        $this->assertSame('data:', $data->source);
        $this->assertTrue($data->risky);
        $this->assertSame("'wasm-unsafe-eval'", $wasm->source);
        $this->assertFalse($wasm->risky);
        $this->assertStringContainsString("'unsafe-hashes'", (string) $suggestions['script-src-attr'][0]->note);
        $this->assertTrue($suggestions['require-trusted-types-for'][0]->risky);
        $this->assertTrue($suggestions['frame-src'][0]->risky);

        $this->assertSame(["script-src 'wasm-unsafe-eval';"], $suggester->draftLines($suggestions));
    }

    public function test_minimum_occurrences_and_merging(): void
    {
        $suggester = new PolicySuggester;
        $suggestions = $suggester->suggest([
            $this->row('img-src', 'https://img.example.net', 1, 1),
            $this->row('img-src', 'https://img.example.net', 2, 1),
            $this->row('img-src', 'https://rare.example.net', 1, 1),
            $this->row('style-src', 'https://fonts.example.net/css/a.css', 6, 2),
        ], 2);

        $this->assertCount(1, $suggestions['img-src']);
        $this->assertSame(2, $suggestions['img-src'][0]->occurrences);
        $this->assertNotNull($suggestions['style-src'][0]->note);
        $this->assertSame([
            'img-src https://img.example.net;',
            'style-src https://fonts.example.net/css/a.css;',
        ], $suggester->draftLines($suggestions));
    }

    public function test_duplicate_rows_are_summed(): void
    {
        $suggestions = (new PolicySuggester)->suggest([
            $this->row('img-src', 'https://img.example.net', 3, 1),
            $this->row('img-src', 'https://img.example.net', 4, 2),
        ]);

        $this->assertCount(1, $suggestions['img-src']);
        $this->assertSame(7, $suggestions['img-src'][0]->occurrences);
        $this->assertSame(3, $suggestions['img-src'][0]->pages);
    }

    /**
     * @return array{directive: string, blocked: string, occurrences: int, pages: int}
     */
    private function row(string $directive, string $blocked, int $occurrences, int $pages): array
    {
        return ['directive' => $directive, 'blocked' => $blocked, 'occurrences' => $occurrences, 'pages' => $pages];
    }
}
