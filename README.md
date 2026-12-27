# laravel-csp-reports

[![CI](https://github.com/thanhan92f1/laravel-csp-reports/actions/workflows/ci.yml/badge.svg)](https://github.com/thanhan92f1/laravel-csp-reports/actions/workflows/ci.yml)

Collect and make sense of browser security reports in Laravel 11 and 12 apps.

Browsers can tell you when your Content-Security-Policy blocks something,
when a cross-origin isolation policy (COEP/COOP) bites, when a page uses a
deprecated API, when the browser intervened or the tab crashed, and when a
request failed at the network level (NEL). In practice those reports arrive in
two different JSON formats, are full of browser-extension noise, repeat
thousands of times and can contain personal data in URLs.

This package gives you:

* **A collection endpoint** registered for you (`POST /csp-reports` by default)
  that accepts both the legacy CSP format (`application/csp-report`, sent for
  `report-uri`) and the Reporting API format (`application/reports+json`,
  batched, sent for `report-to`). It is rate limited, CSRF-free by design,
  size limited and validates JSON strictly.
* **One normalised schema** for every report: type, document URL (query string
  stripped by default), blocked URL reduced to its origin (or to `data:`,
  `blob:`, `inline`, `eval`, ...), effective directive, disposition
  (`enforce` / `report`), source file, line and column, status code, a subtype
  (deprecation id, NEL error type, crash reason, ...), the browser family and a
  short sample.
* **Storage with deduplication**: one database row per distinct problem
  (fingerprint) with an occurrence counter and first/last-seen timestamps,
  pruned with `model:prune`. Or a log-channel-only mode.
* **A header helper** that adds `Reporting-Endpoints` and appends
  `report-to` / `report-uri` to the CSP header you already send. It does not
  build policies, so it works next to spatie/laravel-csp or a hand-written
  header.
* **Artisan commands**: `csp-reports:summary`, `csp-reports:suggest` (draft
  policy additions for a human to review) and `csp-reports:prune`.
* **Noise filtering** for browser extensions plus your own patterns, and a
  `ReportReceived` event for custom alerting.

## Requirements

* PHP 8.2, 8.3 or 8.4
* Laravel 11 or 12

## Installation

```bash
composer require thanhan92f1/laravel-csp-reports
php artisan migrate
```

The service provider is auto-discovered and the migration is loaded
automatically. To customise the configuration or manage the migration
yourself:

```bash
php artisan vendor:publish --tag=csp-reports-config
php artisan vendor:publish --tag=csp-reports-migrations   # then set database.load_migrations = false
```

## Quick start

1. Make sure reports can reach the endpoint. If you already send a CSP header
   (from spatie/laravel-csp, a middleware of your own or your web server),
   add the bundled middleware so that the reporting directives are appended:

   ```php
   // bootstrap/app.php (Laravel 11+)
   use LaravelCspReports\Http\Middleware\AddReportingHeaders;

   ->withMiddleware(function (Middleware $middleware) {
       // Prepend so it runs *outside* the middleware that sets the policy
       // and therefore sees the final header on the way out.
       $middleware->web(prepend: [AddReportingHeaders::class]);
   })
   ```

   or per route with the `csp-reports.headers` alias. A response that had

   ```
   Content-Security-Policy: default-src 'self'; script-src 'self'
   ```

   leaves with

   ```
   Content-Security-Policy: default-src 'self'; script-src 'self'; report-uri https://app.example.com/csp-reports; report-to csp-endpoint
   Reporting-Endpoints: csp-endpoint="https://app.example.com/csp-reports", default="https://app.example.com/csp-reports"
   ```

   Directives that are already present are never changed or duplicated.
   `report-uri` is kept for browsers that do not support `report-to` yet.
   The `default` endpoint is where browsers send deprecation, intervention and
   crash reports.

2. Start with a `Content-Security-Policy-Report-Only` header to learn what a
   policy would block without breaking anything; both headers are handled.

3. Look at what came in:

   ```bash
   php artisan csp-reports:summary --days=7
   php artisan csp-reports:suggest --days=30 --min=5
   ```

4. Schedule pruning (see [Retention and pruning](#retention-and-pruning)).

If you cannot use the middleware, the header editing is available as plain
functions:

```php
use LaravelCspReports\Support\CspHeader;

$header = CspHeader::withReporting($existingPolicy, route('csp-reports.store'), 'csp-endpoint');
```

## The endpoint

| Request | Response |
| --- | --- |
| Valid report or batch (also when everything in it was filtered out) | `204 No Content` |
| Content type other than `application/csp-report`, `application/reports+json` or `application/json` | `415` |
| Body larger than `limits.max_body_bytes` (64 KiB), checked on `Content-Length` and on the body | `413` |
| Invalid JSON, nesting deeper than `limits.max_json_depth`, or neither shape | `400` |
| More than `route.rate_limit` requests per minute from one IP (default 120) | `429` |

* The route is registered outside the `web` middleware group, so there is no
  session, no cookie and no CSRF token check. Browsers send reports without
  credentials, so a CSRF check could never pass.
* Batches are capped at `limits.max_reports_per_request` (50) reports; the
  rest is ignored. Malformed entries inside a batch are skipped individually.
* Only report types listed in `types` are stored: `csp-violation`, `coep`,
  `coop`, `deprecation`, `intervention`, `crash` and `network-error` by
  default.
* Path, domain, name and extra middleware are configurable under `route`.
  Set `route.enabled` to `false` to register your own route pointing at
  `LaravelCspReports\Http\Controllers\ReportController`.

### Normalised fields

| Field | Source | Notes |
| --- | --- | --- |
| `type` | report type | `csp-violation` for legacy reports |
| `document_url` | `document-uri` / `documentURL` / report `url` | query, fragment and user info removed by default |
| `blocked_url` | `blocked-uri` / `blockedURL` | `https://host[:port]` origin, or `inline`, `eval`, `wasm-eval`, `self`, `trusted-types-*`, `data:`, `blob:`, `<scheme>:` |
| `effective_directive` | `effective-directive`, else first token of `violated-directive` | lower-cased |
| `disposition` | `disposition` | `enforce` or `report` (COEP's `reporting` becomes `report`), otherwise null |
| `source_file`, `line_number`, `column_number` | as reported | URL sanitised like `document_url` |
| `status_code` | `status-code` / `statusCode` / NEL `status_code` | |
| `subtype` | deprecation/intervention `id`, crash `reason`, COEP/COOP/NEL `type` | |
| `user_agent_family` | report `user_agent`, else request `User-Agent` | `Chrome`, `Edge`, `Firefox`, `Safari`, `Opera`, `Samsung Internet`, `Bot`, `Other` |
| `sample` | `script-sample` / `sample` | truncated to 100 characters |
| `body` | body of non-CSP reports | URL-like keys sanitised; dropped when larger than 8 KiB |

Reports that share type, document URL, blocked URL, directive, disposition,
source location and subtype have the same fingerprint and are counted on one
row; the browser family and sample of the latest occurrence are kept.

## Configuration

All options live in `config/csp-reports.php`. The most important ones:

```php
'storage' => 'database',            // or 'log'
'log' => ['channel' => null, 'level' => 'warning'],
'retention_days' => 30,             // 0 keeps reports forever

'privacy' => [
    'strip_query' => true,          // remove ?query from stored URLs
    'store_sample' => true,
    'max_sample_length' => 100,
    'store_body' => true,
],
'blocked_url' => 'origin',          // or 'url' to keep the path

'ignore' => [
    'schemes' => ['chrome-extension', 'moz-extension', 'safari-extension', 'safari-web-extension', 'ms-browser-extension'],
    'patterns' => ['#^https://ads\.example\.net#'],
    'types' => ['deprecation'],
],
'allowed_document_hosts' => ['example.com', '*.example.com'],

'reporting' => [
    'group' => 'csp-endpoint',
    'register_default' => true,
    'endpoint_url' => null,         // defaults to the package route
    'add_report_to' => true,
    'add_report_uri' => true,
],
```

Environment variables are provided for the common ones: `CSP_REPORTS_PATH`,
`CSP_REPORTS_DOMAIN`, `CSP_REPORTS_RATE_LIMIT`, `CSP_REPORTS_STORAGE`,
`CSP_REPORTS_DB_CONNECTION`, `CSP_REPORTS_LOG_CHANNEL`,
`CSP_REPORTS_RETENTION_DAYS` and `CSP_REPORTS_ENDPOINT_URL`.

### Noise filtering

Browser extensions inject scripts and styles into every page and produce a
large share of all CSP reports. Reports whose blocked URL, source file or
document URL use one of `ignore.schemes` are dropped. `ignore.patterns` are
PCRE patterns matched against the normalised blocked URL, source file,
document URL, sample and subtype; an invalid pattern throws on the first
request so a typo does not silently disable filtering. Use
`allowed_document_hosts` to drop reports sent for pages that are not yours
(anyone can POST to a public endpoint).

## Events and alerting

`LaravelCspReports\Events\ReportReceived` is dispatched for every report that
passed filtering and was stored. It carries a `NormalizedReport`:

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use LaravelCspReports\Events\ReportReceived;

Event::listen(function (ReportReceived $event) {
    $report = $event->report;

    if ($report->type === 'csp-violation' && $report->disposition === 'enforce'
        && $report->effectiveDirective === 'script-src-elem') {
        Notification::route('mail', 'security@example.com')
            ->notify(new BlockedScript($report->blockedUrl, $report->documentUrl));
    }
});
```

The event fires for every occurrence, including duplicates; debounce in your
listener (for example with `Cache::add()` on `$report->fingerprint()`) before
paging anyone. Queue the listener if it calls external services.

## Commands

### `csp-reports:summary`

```
php artisan csp-reports:summary [--days=7] [--limit=10] [--type=csp-violation]
```

Prints the totals and the top types, effective directives, blocked URLs,
pages and subtypes. Rows are selected by last-seen time, so the counts of a
report seen again in the period include its earlier occurrences.

### `csp-reports:suggest`

```
php artisan csp-reports:suggest [--days=30] [--min=1] [--disposition=enforce|report]
```

Groups CSP violations by directive and drafts the source expressions that
would allow them:

```
WARN  DRAFT: nothing has been applied to your policy.

Review every line before using it. Blocked resources may be attacks or browser
extensions; only allow sources you recognise. Based on the last 30 day(s).

script-src-elem
  + https://cdn.example.net  (40 occurrence(s) on 2 page(s))
  ? inline  (20 occurrence(s) on 1 page(s))
      Inline code blocked: add a 'nonce-...' or 'sha256-...' source. Avoid 'unsafe-inline'.

Draft additions (merge into the matching directives of your existing policy by hand):
  script-src-elem https://cdn.example.net;
```

`+` lines are concrete candidates; `?` lines need a decision (inline code,
`eval`, `data:` in script directives, Trusted Types, unusual schemes) and are
never included in the draft lines. Blocked resources can be attacks or
extensions: only allow sources you recognise. The command never changes any
policy.

### `csp-reports:prune`

```
php artisan csp-reports:prune [--days=N] [--dry-run]
```

Deletes rows not seen for `retention_days` (or `--days`) in batches of 1000.

## Retention and pruning

`CspReport` uses Laravel's `MassPrunable`, so the standard command works as
well. `model:prune` only discovers models in `app/Models` by default, so
name the model explicitly:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;
use LaravelCspReports\Models\CspReport;

Schedule::command('model:prune', ['--model' => [CspReport::class]])->daily();
// or: Schedule::command('csp-reports:prune')->daily();
```

## Privacy

Reports are sent by your visitors' browsers and describe the pages they were
on. They can contain personal data:

* **URLs**: document, referrer, source and blocked URLs can carry e-mail
  addresses, tokens, order numbers or search terms in query strings. By
  default query strings, fragments and user info are removed before storage,
  blocked URLs are reduced to their origin and `data:` / `blob:` URLs to their
  scheme. Paths are kept; avoid personal data in paths or filter them with
  `ignore.patterns`.
* **Samples**: the first characters of blocked inline code may contain data
  rendered into the page. Disable with `privacy.store_sample = false`.
* **User agents**: only the browser family is stored, never the full string.
  IP addresses are used for rate limiting only and are not stored.
* **Retention**: reports are pruned 30 days after they were last seen by
  default. Schedule pruning and choose a period that matches your privacy
  notice.
* NEL bodies include the IP address of *your* server that was contacted
  (`server_ip`) and the request method and protocol.

Mention security reporting in your privacy notice if your jurisdiction
requires it.

## Limitations

* Cross-origin endpoints: if reports are sent to a different origin, the
  Reporting API performs a CORS preflight that this package does not answer.
  Use a same-origin endpoint or configure Laravel's CORS middleware for the
  path.
* The package does not emit `NEL`, `Report-To` (the obsolete header that NEL
  still relies on in Chromium), or `report-to` parameters for
  `Cross-Origin-Embedder-Policy` / `Cross-Origin-Opener-Policy`. Add
  `report-to="csp-endpoint"` to those headers yourself; reports arriving at the
  endpoint are handled.
* Browsers deliver Reporting API reports with a delay and may drop them;
  reports are a sample, not an exact count.
* The endpoint is public. Rate limiting, size limits and
  `allowed_document_hosts` reduce abuse, but anyone can submit fabricated
  reports. Treat the data as untrusted hints.
* The summary period filters on last-seen time; per-day counts are not kept.
* `csp-reports:suggest` maps blocked values to source expressions; it does not
  know your existing policy, so some suggestions may already be allowed by
  another directive (for example `default-src`).

## Related projects

* [secheaders](https://github.com/thanhan92f1/secheaders) - a Go command-line
  checker for HTTP security headers.
* [laravel-ratelimit-headers](https://github.com/thanhan92f1/laravel-ratelimit-headers) -
  IETF RateLimit headers for Laravel's throttle middleware.

## Development

```bash
composer install
composer test      # PHPUnit with Orchestra Testbench
composer analyse   # PHPStan level 8 with Larastan
composer lint      # Laravel Pint
```

## License

MIT. See [LICENSE](LICENSE).
