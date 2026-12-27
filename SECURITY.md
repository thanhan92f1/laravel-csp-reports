# Security policy

## Supported versions

Only the latest released minor version receives security fixes.

## Reporting a vulnerability

Please do **not** open a public issue for security problems.

Use GitHub's private vulnerability reporting instead: open the repository's
**Security** tab and choose **Report a vulnerability**
(<https://github.com/thanhan92f1/laravel-csp-reports/security/advisories/new>).

Issues of particular interest: ways to bypass the body size, depth or rate
limits of the collection endpoint, personal data (query strings, user agent
strings, IP addresses) reaching storage despite the privacy defaults, report
content that can inject into log files or command output, and anything that
lets a crafted report cause excessive database work.
