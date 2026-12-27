<?php

namespace LaravelCspReports\Tests\Unit;

use LaravelCspReports\Support\UrlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UrlSanitizerTest extends TestCase
{
    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function urls(): iterable
    {
        yield 'query and fragment removed' => ['https://www.example.com/a/b?token=1#x', 'https://www.example.com/a/b'];
        yield 'user info removed' => ['https://user:secret@www.example.com/p', 'https://www.example.com/p'];
        yield 'host lower-cased' => ['https://WWW.Example.COM/Path', 'https://www.example.com/Path'];
        yield 'default port dropped' => ['https://www.example.com:443/', 'https://www.example.com/'];
        yield 'custom port kept' => ['http://www.example.com:8080/x', 'http://www.example.com:8080/x'];
        yield 'ipv6 host' => ['http://[2001:db8::1]:8443/x?y', 'http://[2001:db8::1]:8443/x'];
        yield 'data url reduced to scheme' => ['data:text/html;base64,PHNjcmlwdD4=', 'data:'];
        yield 'blob url reduced to scheme' => ['blob:https://www.example.com/1f0c5d2e', 'blob:'];
        yield 'about kept without query' => ['about:srcdoc?x', 'about:srcdoc'];
        yield 'extension keeps scheme and host' => ['chrome-extension://abcdef/inject.js?x=1', 'chrome-extension://abcdef/inject.js'];
        yield 'relative path' => ['/login?next=/admin#top', '/login'];
        yield 'empty' => ['  ', null];
        yield 'null' => [null, null];
    }

    #[DataProvider('urls')]
    public function test_url(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, (new UrlSanitizer)->url($input));
    }

    public function test_query_can_be_kept_but_fragment_never(): void
    {
        $sanitizer = new UrlSanitizer(stripQuery: false);

        $this->assertSame('https://www.example.com/s?q=term', $sanitizer->url('https://www.example.com/s?q=term#frag'));
        $this->assertSame('/s?q=term', $sanitizer->url('/s?q=term#frag'));
    }

    public function test_long_urls_are_truncated(): void
    {
        $url = (new UrlSanitizer(maxLength: 40))->url('https://www.example.com/'.str_repeat('a', 100));

        $this->assertNotNull($url);
        $this->assertSame(40, strlen($url));
    }

    public function test_origin(): void
    {
        $sanitizer = new UrlSanitizer;

        $this->assertSame('https://cdn.example.net', $sanitizer->origin('https://cdn.example.net/lib.js?v=1'));
        $this->assertSame('wss://live.example.net:8443', $sanitizer->origin('wss://live.example.net:8443/socket'));
        $this->assertSame('http://198.51.100.7', $sanitizer->origin('http://198.51.100.7:80/x'));
        $this->assertSame('data:', $sanitizer->origin('data:image/png;base64,AAAA'));
        $this->assertNull($sanitizer->origin('/relative'));
        $this->assertNull($sanitizer->origin(''));
    }

    public function test_host_and_scheme(): void
    {
        $this->assertSame('www.example.com', UrlSanitizer::host('https://WWW.example.com/x'));
        $this->assertSame('2001:db8::1', UrlSanitizer::host('https://[2001:db8::1]/'));
        $this->assertNull(UrlSanitizer::host('/relative'));
        $this->assertNull(UrlSanitizer::host(null));

        $this->assertSame('moz-extension', UrlSanitizer::scheme('MOZ-EXTENSION://id/x.js'));
        $this->assertNull(UrlSanitizer::scheme('inline'));
    }
}
