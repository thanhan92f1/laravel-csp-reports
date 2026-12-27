<?php

namespace LaravelCspReports\Http\Controllers;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use JsonException;
use LaravelCspReports\Events\ReportReceived;
use LaravelCspReports\Storage\ReportStore;
use LaravelCspReports\Support\InvalidReportException;
use LaravelCspReports\Support\NoiseFilter;
use LaravelCspReports\Support\ReportNormalizer;

/**
 * Receives legacy CSP reports (application/csp-report) and Reporting API
 * batches (application/reports+json).
 */
final class ReportController
{
    private const CONTENT_TYPES = [
        'application/csp-report',
        'application/reports+json',
        'application/json',
    ];

    public function __invoke(
        Request $request,
        Repository $config,
        ReportNormalizer $normalizer,
        NoiseFilter $filter,
        ReportStore $store,
        Dispatcher $events,
    ): Response {
        $maxBytes = self::int($config->get('csp-reports.limits.max_body_bytes'), 65536);
        $declared = $request->headers->get('Content-Length');

        if ($declared !== null && ctype_digit($declared) && (int) $declared > $maxBytes) {
            return $this->reply(413);
        }

        $contentType = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type', ''), 2)[0]));

        if (! in_array($contentType, self::CONTENT_TYPES, true)) {
            return $this->reply(415);
        }

        $raw = $request->getContent();

        if (strlen($raw) > $maxBytes) {
            return $this->reply(413);
        }

        try {
            $payload = json_decode($raw, true, max(2, self::int($config->get('csp-reports.limits.max_json_depth'), 12)), JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->reply(400);
        }

        if (! is_array($payload)) {
            return $this->reply(400);
        }

        try {
            $reports = $normalizer->normalize(
                $payload,
                $request->userAgent(),
                self::int($config->get('csp-reports.limits.max_reports_per_request'), 50),
            );
        } catch (InvalidReportException) {
            return $this->reply(400);
        }

        foreach ($reports as $report) {
            if ($filter->isNoise($report)) {
                continue;
            }

            $store->store($report);
            $events->dispatch(new ReportReceived($report));
        }

        return $this->reply(204);
    }

    private function reply(int $status): Response
    {
        return new Response('', $status, ['Cache-Control' => 'no-store']);
    }

    private static function int(mixed $value, int $default): int
    {
        return is_numeric($value) ? (int) $value : $default;
    }
}
