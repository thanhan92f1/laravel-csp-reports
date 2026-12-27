# Contributing

Thanks for taking the time to help.

* Open an issue before large changes so the direction can be agreed first.
* Every behaviour change needs a test. Endpoint changes need a feature test
  that posts a real report body (add a fixture under `tests/Fixtures`);
  normalisation changes need a unit test.
* Fixtures must be synthetic: use `example.com`, `example.net`,
  `example.org` and the documentation IP ranges (192.0.2.0/24,
  198.51.100.0/24, 203.0.113.0/24, 2001:db8::/32). Never paste reports
  collected from a real site.
* Keep the package a collector: it should not grow into a CSP policy
  builder.

## Local checks

```bash
composer install
composer test      # PHPUnit with Orchestra Testbench
composer analyse   # PHPStan level 8 with Larastan
composer lint      # Laravel Pint (composer format to fix)
```

CI runs the same commands on PHP 8.2, 8.3 and 8.4 against Laravel 11 and
12, plus a gitleaks secret scan.
