<?php

namespace LaravelCspReports\Storage;

use LaravelCspReports\NormalizedReport;

interface ReportStore
{
    public function store(NormalizedReport $report): void;
}
