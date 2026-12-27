# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-28

### Added

- Rate-limited, CSRF-free `POST /csp-reports` endpoint (configurable path,
  domain, name and middleware) accepting legacy `application/csp-report`
  reports and Reporting API `application/reports+json` batches, with body
  size, JSON depth and batch size limits.
- Normalisation of `csp-violation`, `coep`, `coop`, `deprecation`,
  `intervention`, `crash` and `network-error` reports into one schema, with
  query strings stripped from URLs and blocked URLs reduced to their origin
  by default.
- Database storage with fingerprint deduplication, occurrence counter,
  first/last-seen timestamps and `MassPrunable` retention; log-channel-only
  storage mode.
- `AddReportingHeaders` middleware and `CspHeader` helper that add
  `Reporting-Endpoints` and append `report-to` / `report-uri` to existing
  CSP headers.
- `csp-reports:summary`, `csp-reports:suggest` and `csp-reports:prune`
  Artisan commands.
- Browser-extension noise filter, configurable ignore patterns and types,
  allowed document hosts, and the `ReportReceived` event.

[Unreleased]: https://github.com/thanhan92f1/laravel-csp-reports/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/thanhan92f1/laravel-csp-reports/releases/tag/v0.1.0
