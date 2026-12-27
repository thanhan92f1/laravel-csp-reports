<?php

namespace LaravelCspReports\Support;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Routing\Router;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds Reporting-Endpoints and appends report-to / report-uri to the CSP
 * headers already present on a response.
 */
final class ReportingHeaders
{
    /**
     * @param  list<string>  $headers
     */
    public function __construct(
        private readonly string $endpointUrl,
        private readonly string $group = 'csp-endpoint',
        private readonly bool $registerDefault = true,
        private readonly bool $addReportTo = true,
        private readonly bool $addReportUri = true,
        private readonly array $headers = ['Content-Security-Policy', 'Content-Security-Policy-Report-Only'],
    ) {}

    public static function fromConfig(Repository $config, UrlGenerator $urls, Router $router): self
    {
        $endpoint = $config->get('csp-reports.reporting.endpoint_url');

        if (! is_string($endpoint) || $endpoint === '') {
            $name = $config->get('csp-reports.route.name');
            $path = $config->get('csp-reports.route.path');

            $endpoint = is_string($name) && $router->has($name)
                ? $urls->route($name)
                : $urls->to(is_string($path) ? $path : 'csp-reports');
        }

        $group = $config->get('csp-reports.reporting.group');
        $headers = $config->get('csp-reports.reporting.headers');

        return new self(
            $endpoint,
            is_string($group) && $group !== '' ? $group : 'csp-endpoint',
            (bool) $config->get('csp-reports.reporting.register_default', true),
            (bool) $config->get('csp-reports.reporting.add_report_to', true),
            (bool) $config->get('csp-reports.reporting.add_report_uri', true),
            Field::stringList($headers),
        );
    }

    public function endpointUrl(): string
    {
        return $this->endpointUrl;
    }

    public function apply(Response $response): Response
    {
        foreach ($this->headers as $name) {
            $values = [];

            foreach ($response->headers->all($name) as $value) {
                if ($value !== null && trim($value) !== '') {
                    $values[] = CspHeader::withReporting(
                        $value,
                        $this->addReportUri ? $this->endpointUrl : null,
                        $this->addReportTo ? $this->group : null,
                    );
                }
            }

            if ($values !== []) {
                $response->headers->set($name, $values);
            }
        }

        if ($this->addReportTo) {
            $endpoints = [$this->group => $this->endpointUrl];

            if ($this->registerDefault) {
                $endpoints['default'] = $this->endpointUrl;
            }

            $response->headers->set('Reporting-Endpoints', CspHeader::mergeReportingEndpoints(
                $response->headers->get('Reporting-Endpoints'),
                $endpoints,
            ));
        }

        return $response;
    }
}
