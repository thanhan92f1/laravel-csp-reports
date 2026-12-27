<?php

namespace LaravelCspReports\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LaravelCspReports\Support\ReportingHeaders;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds Reporting-Endpoints and appends report-to / report-uri to the CSP
 * headers set by inner middleware (for example spatie/laravel-csp) or by
 * the application. Register it outside (before) the middleware that sets
 * the policy so it sees the final header.
 */
final class AddReportingHeaders
{
    public function __construct(
        private readonly ReportingHeaders $headers,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->headers->apply($next($request));
    }
}
