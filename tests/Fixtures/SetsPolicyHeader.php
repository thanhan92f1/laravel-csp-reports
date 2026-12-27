<?php

namespace LaravelCspReports\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stands in for a policy package that sets the CSP header in middleware.
 */
final class SetsPolicyHeader
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Content-Security-Policy', "script-src 'nonce-abc'");

        return $response;
    }
}
