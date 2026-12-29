# Stopwatch for PHP & Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/sandermuller/stopwatch.svg?style=flat-square)](https://packagist.org/packages/sandermuller/stopwatch)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/sandermuller/stopwatch/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/sandermuller/stopwatch/actions/workflows/run-tests.yml)
[![GitHub PHPStan Action Status](https://img.shields.io/github/actions/workflow/status/sandermuller/stopwatch/phpstan.yml?branch=main&label=phpstan&style=flat-square)](https://github.com/sandermuller/stopwatch/actions?query=workflow%3Aphpstan+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/sandermuller/stopwatch.svg?style=flat-square)](https://packagist.org/packages/sandermuller/stopwatch)
[![License](https://img.shields.io/packagist/l/sandermuller/stopwatch.svg?style=flat-square)](LICENSE)
[![Laravel Compatibility](https://badge.laravel.cloud/badge/sandermuller/stopwatch?style=flat)](https://packagist.org/packages/sandermuller/stopwatch)

A lightweight profiler for PHP and Laravel. Add checkpoints, measure closures, track queries, memory and outbound HTTP, and see where the time goes. Use it when a request, command or job feels slow and an APM is more than you need. It runs in production, in tests and in CI.

It also works as a debugger you read afterwards: with `STOPWATCH_DEBUG=true`, `stopwatch()->probe('label', [...])` calls are written to disk as they happen, and `php artisan stopwatch:runs:show latest` shows their values in execution order. An AI agent can run that loop on its own.

**PHP 8.4+ · Laravel 12.x / 13.x**

## Installation

```bash
composer require sandermuller/stopwatch
php artisan vendor:publish --tag=stopwatch-config   # optional
```

## Quick start

```php
stopwatch()->withQueryTracking()->start();

$users  = User::all();
stopwatch()->checkpoint('Load users');

$orders = Order::where('status', 'pending')->get();
stopwatch()->checkpoint('Load orders');

stopwatch()->toLog('Profile:');
// Profile:
//   [3ms / 3ms]   Load users  (queries=1)
//   [12ms / 15ms] Load orders (queries=1)
//   Total: 15ms
```

`checkpoint()` starts the stopwatch on its own, so `start()` is only needed to reset an earlier run.

Render it as a self-contained HTML card instead:

```blade
@stopwatch
```

![The rendered card](rendered-stopwatch.png)

## Documentation

Published at https://sandermuller.github.io/Stopwatch/.

- [Why Stopwatch?](https://sandermuller.github.io/Stopwatch/why-stopwatch): what it answers, and when an APM is the better tool
- [Installation](https://sandermuller.github.io/Stopwatch/installation) · [Getting started](https://sandermuller.github.io/Stopwatch/getting-started) · [Checkpoints](https://sandermuller.github.io/Stopwatch/checkpoints) · [Query, memory and HTTP tracking](https://sandermuller.github.io/Stopwatch/tracking)
- [HTML report](https://sandermuller.github.io/Stopwatch/html-report) · [Profiler toolbar](https://sandermuller.github.io/Stopwatch/profiler-toolbar) · [Server-Timing and Debugbar](https://sandermuller.github.io/Stopwatch/server-timing)
- [Persistent run log](https://sandermuller.github.io/Stopwatch/run-log) · [Crash diagnostics](https://sandermuller.github.io/Stopwatch/crash-diagnostics) · [Debugging with probes](https://sandermuller.github.io/Stopwatch/debugging)
- [Slow-run notifications](https://sandermuller.github.io/Stopwatch/notifications) · [AI assistant integration](https://sandermuller.github.io/Stopwatch/ai-assistant) · [Standalone PHP](https://sandermuller.github.io/Stopwatch/standalone)
- [Configuration](https://sandermuller.github.io/Stopwatch/configuration) · [API](https://sandermuller.github.io/Stopwatch/api)

The sources are in [`docs/`](docs/README.md).

## About the author

[<img src="https://www.scode.nl/open-source.png" width="420" alt="Scode: I build and launch Laravel products for a fixed price per deliverable">](https://www.scode.nl)

I'm [Sander Muller](https://github.com/SanderMuller), a freelance Laravel developer from the Netherlands. At [Scode](https://www.scode.nl) I build and launch Laravel products for a fixed price per deliverable.

Do you have a project in mind? [Tell me about it](https://www.scode.nl/#contact), or have a look at [my other packages](https://packagist.org/packages/sandermuller/).

## Testing

```bash
composer test
```

## Changelog

[CHANGELOG](CHANGELOG.md) lists the recent changes.

## Contributing

[CONTRIBUTING](CONTRIBUTING.md) covers local setup and the pull-request process.

## Security vulnerabilities

Report a vulnerability through [the security policy](../../security/policy) rather than a public issue.

## Credits

- [Sander Muller](https://github.com/SanderMuller)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see the [License File](LICENSE) for more information.
