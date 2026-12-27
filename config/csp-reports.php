<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Collection endpoint
    |--------------------------------------------------------------------------
    |
    | The package registers a POST route that browsers send reports to. It is
    | deliberately outside the "web" middleware group, so it has no session,
    | no cookies and no CSRF check. Requests are rate limited per client IP.
    |
    */

    'route' => [
        'enabled' => env('CSP_REPORTS_ROUTE_ENABLED', true),
        'path' => env('CSP_REPORTS_PATH', 'csp-reports'),
        'domain' => env('CSP_REPORTS_DOMAIN'),
        'name' => 'csp-reports.store',
        'middleware' => [],

        // Maximum requests per minute per client IP. 0 disables the limit.
        'rate_limit' => (int) env('CSP_REPORTS_RATE_LIMIT', 120),
    ],

    'limits' => [
        // Bodies larger than this are rejected with 413 before decoding.
        'max_body_bytes' => 65536,

        // Reports beyond this count in one Reporting API batch are dropped.
        'max_reports_per_request' => 50,

        // Maximum JSON nesting depth accepted by the decoder.
        'max_json_depth' => 12,
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | "database" stores one row per distinct report (by fingerprint) with an
    | occurrence counter. "log" writes every accepted report to a log channel
    | and keeps nothing in the database.
    |
    */

    'storage' => env('CSP_REPORTS_STORAGE', 'database'),

    'database' => [
        'connection' => env('CSP_REPORTS_DB_CONNECTION'),
        'table' => 'csp_reports',

        // Run the bundled migration automatically. Disable this if you
        // publish the migration and manage it yourself.
        'load_migrations' => true,
    ],

    'log' => [
        'channel' => env('CSP_REPORTS_LOG_CHANNEL'),
        'level' => 'warning',
    ],

    // Rows not seen for this many days are removed by model:prune and
    // csp-reports:prune. Set to 0 or null to keep reports forever.
    'retention_days' => (int) env('CSP_REPORTS_RETENTION_DAYS', 30),

    // Reporting API report types that are accepted. Anything else is dropped.
    'types' => [
        'csp-violation',
        'coep',
        'coop',
        'deprecation',
        'intervention',
        'crash',
        'network-error',
    ],

    /*
    |--------------------------------------------------------------------------
    | Privacy
    |--------------------------------------------------------------------------
    |
    | Report URLs can carry personal data in query strings (tokens, e-mail
    | addresses, search terms). Query strings, fragments and user info are
    | removed by default. Only the browser family is kept from user agents.
    |
    */

    'privacy' => [
        'strip_query' => true,
        'store_sample' => true,
        'max_sample_length' => 100,

        // Store the (URL-sanitised) body of non-CSP report types.
        'store_body' => true,
    ],

    // How blocked URLs are stored: "origin" (scheme://host:port) or "url"
    // (full URL, still subject to privacy.strip_query).
    'blocked_url' => 'origin',

    /*
    |--------------------------------------------------------------------------
    | Noise filtering
    |--------------------------------------------------------------------------
    */

    'ignore' => [
        // Reports whose blocked URL, source file or document URL uses one of
        // these schemes are dropped (browser extensions inject them).
        'schemes' => [
            'chrome-extension',
            'moz-extension',
            'safari-extension',
            'safari-web-extension',
            'ms-browser-extension',
        ],

        // PCRE patterns matched against the normalised blocked URL, source
        // file, document URL, sample and subtype. Any match drops the report.
        'patterns' => [],

        // Report types to drop entirely, e.g. ['deprecation'].
        'types' => [],
    ],

    // When non-empty, only reports whose document host matches one of these
    // entries are kept. A leading "*." matches any subdomain.
    'allowed_document_hosts' => [],

    /*
    |--------------------------------------------------------------------------
    | Response headers (AddReportingHeaders middleware)
    |--------------------------------------------------------------------------
    */

    'reporting' => [
        // Endpoint group name used in Reporting-Endpoints and report-to.
        'group' => 'csp-endpoint',

        // Also register the endpoint as "default", which is where browsers
        // send deprecation, intervention and crash reports.
        'register_default' => true,

        // Override the endpoint URL (defaults to the package route).
        'endpoint_url' => env('CSP_REPORTS_ENDPOINT_URL'),

        'add_report_to' => true,
        'add_report_uri' => true,

        // Existing headers that get report-to / report-uri appended.
        'headers' => [
            'Content-Security-Policy',
            'Content-Security-Policy-Report-Only',
        ],
    ],

];
