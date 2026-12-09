# Changelog

All notable changes to this project are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project follows
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

> This file is auto-populated by CI on release. To document a change for an
upcoming release, add it to `RELEASE_NOTES_<version>.md` at the repo root —
the release workflow promotes it into this file as part of the tag flow.

## [v0.16.2](https://github.com/SanderMuller/Stopwatch/compare/v0.16.1...v0.16.2) - 2026-12-09

<!-- verified-sha: 42bce341e7f9f74458c88cad9b75b1c4573b27f0 -->

## Internal

- Bumped the dev dependency `boundwize/structarmed` to `^0.22`.
- The test that checks that a run log never stores exception arguments now also proves this under a production `php.ini`.
- A test now pins the keys of a checkpoint in `toArray()` and their order.
- `composer qa` checks `.gitattributes` against a new `.lpv` export-ignore list.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.16.1...v0.16.2

## [v0.16.1](https://github.com/SanderMuller/Stopwatch/compare/v0.16.0...v0.16.1) - 2026-12-09

<!-- verified-sha: 3e57db5ff23b0f4ce4fb91a91899b79116ad62a4 -->

## Fixed

- Fixed a query that Laravel reports without a time (`QueryExecuted::$time` is `null`): it now counts as 0 ms, and its `durationMs` is `0.0` instead of `null`.

## Changed

- The Composer archive no longer ships `CHANGELOG.md` and `rendered-stopwatch.png`.

## Internal

- PHPStan now analyses the tests and the workbench at level max, as well as `src/`.
- The test suite runs in random order and fails on warnings and risky tests.
- Aligned the CI workflows and dev tooling with the shared package setup. The changelog workflow inserts release entries as text, so code blocks keep their lines.
- Bumped `zizmorcore/zizmor-action` and a docs dependency (#15, #17, #18, #19, #22).

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.16.0...v0.16.1

## [v0.16.0](https://github.com/SanderMuller/Stopwatch/compare/v0.15.0...v0.16.0) - 2026-10-19

<!-- verified-sha: 016ff00c4a2cb53d19d374b4b53fe6d9cc45c413 -->
### Changed

- Run-log `recorded_at` is now the run's start time; `stopwatch:runs:list` labels the column `Started`.
  Run files written before this release keep the end time until pruning removes them.
- The Debugbar timeline now shows checkpoints shorter than 1ms at their real width.
- `started()` now returns false after auto lifecycle drops a run without checkpoints.

### Fixed

- Fixed runs captured with `TRANSIENT_EXCEPTION` missing from `stopwatch:runs:list --threw` and the MCP `threw` filter.
- Fixed a deferred job losing its run after an earlier job recorded no checkpoints.
- Fixed `STOPWATCH_INJECT=false`, `null`, `true` or a typo registering the toolbar middleware and forcing tracking.
- Fixed a published `run_log` config without `min_duration_ms` logging every run; it now skips runs under 50ms.
- Fixed `timeSinceLastCheckpoint()` counting on after `stop()` when no checkpoint was recorded.

### Internal

- Added StructArmed architecture checks to QA and CI (#12, #13) — thanks @samsonasik.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.15.0...v0.16.0

## [v0.15.0](https://github.com/SanderMuller/Stopwatch/compare/v0.14.0...v0.15.0) - 2026-10-05

<!-- verified-sha: e229755528ae3a7b8faddf61de40c0b6a3bd9126 -->
### Added

- Added debug mode (`STOPWATCH_DEBUG=true`): each checkpoint is written to a per-run JSONL file as it happens.
- Added `probe()` for temporary debug checkpoints, and `runId()`.
- Added the caller `file:line` to every checkpoint (`location` in `toArray()`), shown as a column in debug mode.
- Added `stopwatch:runs:show latest`, `--format=json`, and a State column in `stopwatch:runs:list`.
- Added `stopwatch:runs:diff` to compare two debug runs, including changed metadata values.
- Added automatic start and finish for artisan commands and queued jobs (`STOPWATCH_LOG_AUTO_LIFECYCLE`).
- Added MCP tools for the run log, as a `stopwatch` server and inside Laravel Boost (needs `laravel/mcp`).
- Added an opt-in PHPStan rule that fails on `probe()` calls: `resources/phpstan/no-probes.neon`.
- Added the `stopwatch-debug` agent skill and a "Debugging with probes" docs page.

### Changed

- Arrays and objects in metadata now render as compact JSON, capped at 200 characters, in logs, HTML, Debugbar and mail.
- `StopwatchOutput::Dump` now dumps the metadata array next to the checkpoint line.
- SQL bindings are stored as the database received them: dates in the grammar's format, booleans as `0`/`1`.
- `StopwatchMiddleware::autoStart()` now starts a new run when the previous one ended.
- Run-log frontmatter has a new `job` key.
- `stopwatch:runs:clear` and pruning count a run's `.md` and `.jsonl` files as one run.

### Fixed

- Fixed one invalid UTF-8 metadata or binding value emptying the whole cell in the run log.
- Fixed a `false` SQL binding rendering as an empty string in the HTML query panel.
- Fixed `stopwatch:runs:show` reading a `.md` file outside the runs directory when given a crafted id.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.14.0...v0.15.0

## [v0.14.0](https://github.com/SanderMuller/Stopwatch/compare/v0.13.1...v0.14.0) - 2026-09-02

<!-- verified-sha: 7763cdc493492a9f69d67cec4693e0abe4a48560 -->
### Added

- Each toolbar pill now shows a tooltip that names the metric it reports: total request time against the slow threshold, memory change from start to finish, query count with total query time, and outgoing HTTP request count with total time.
- Toolbar tooltips open on hover and on keyboard focus, and stay inside the viewport in all four toolbar positions.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.13.1...v0.14.0

## [v0.13.1](https://github.com/SanderMuller/Stopwatch/compare/v0.13.0...v0.13.1) - 2026-08-31

<!-- verified-sha: e19d85da769dff5bcde8bbbb908d7ddb14e3d38e -->
### Changed

- Replaced the toolbar's emoji pills with the same inline SVG icons the HTML report uses.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.13.0...v0.13.1

## [v0.13.0](https://github.com/SanderMuller/Stopwatch/compare/v0.12.0...v0.13.0) - 2026-08-30

<!-- verified-sha: d36a3eb7c4fa9188ccb6259480caf58d2c452e76 -->
### Added

- Added `STOPWATCH_INJECT_TRACK` to keep the toolbar from turning the trackers on (default `true`).

### Changed

- The toolbar now tracks queries, memory and outbound HTTP itself, so its counts and memory delta are no longer dashes.
- Toolbar tracking is best effort: a missing `illuminate/database` or `illuminate/http` leaves that column empty instead of throwing. An explicit `STOPWATCH_TRACK_*` still throws.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.12.0...v0.13.0

## [v0.12.0](https://github.com/SanderMuller/Stopwatch/compare/v0.11.0...v0.12.0) - 2026-08-30

<!-- verified-sha: f1613b50fbd22f7ffa909cd4aace148a2543b1d2 -->
### Added

- Added `STOPWATCH_INJECT_AUTO_REGISTER` to turn automatic middleware registration off (default `true`).

### Changed

- Registered the toolbar middleware automatically when `STOPWATCH_INJECT` is not `off`. The environment allow-list and the Octane guard still apply.
- Autostart now runs on every web request under auto-registration, so `Server-Timing`, the run log and notifications activate with it. Opt out:
  ```dotenv
  STOPWATCH_INJECT_AUTO_REGISTER=false
  ```

### Fixed

- Fixed the Debugbar timeline tab never appearing on Debugbar v4 (`fruitcake/laravel-debugbar`).

### Internal

- Added a Getting started page to the documentation site.
- Bumped the `checkout`, `cache` and `zizmor-action` CI actions.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.11.0...v0.12.0

## [v0.11.0](https://github.com/SanderMuller/Stopwatch/compare/v0.10.0...v0.11.0) - 2026-08-29

<!-- verified-sha: 8616bacc2daa697ccd13a6511e00e2a7dd72501f -->
### Breaking

- Dropped Laravel 11 support; `illuminate/*` now requires `^12.0 || ^13.0`. Upgrade to Laravel 12 or later before updating this package.

### Changed

- Moved the documentation to https://sandermuller.github.io/Stopwatch/; the README now links to it.

### Internal

- Upgraded the tooling baseline: larastan 3.10, boost-core 1.8, and the PHPStan and Rector rule packs.
- Fixed two GitHub Actions advisories in `shivammathur/setup-php` (GHSA-5wxr-w449-57cm, GHSA-pqwm-q9pv-ph8r).

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.10.0...v0.11.0

## [v0.10.0](https://github.com/SanderMuller/Stopwatch/compare/v0.9.1...v0.10.0) - 2026-05-06

Renames the bundled Laravel Boost skill from `profile-app` to `stopwatch-profile` so the activation name is package-prefixed and collision-safe in host apps that ship their own skills.

### Breaking changes

- Bundled Boost skill activation name changed from `profile-app` to `stopwatch-profile`. Anyone scripting against the old identifier — by name, by `vendor/sandermuller/stopwatch/resources/boost/skills/profile-app` directory path, or in test assertions — must update. See [UPGRADING.md#upgrading-from-stopwatch-09x-to-010x](UPGRADING.md#upgrading-from-stopwatch-09x-to-010x) for migration steps.

### Internal

- `.agents/skills/` mirror (newly generated by `package-boost:sync` in this version of `sandermuller/package-boost`) is now gitignored and `export-ignore`'d, matching the existing policy for `.claude/skills/` and `.github/skills/`. Vendor-targeted symlinks would otherwise dangle on GitHub web and in fresh clones before `composer install`.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.9.1...v0.10.0

## [v0.9.1](https://github.com/SanderMuller/Stopwatch/compare/v0.9.0...v0.9.1) - 2026-05-06

Dist-tarball + dev-workflow housekeeping. No runtime or public API changes — safe to upgrade from 0.9.0 with no code changes.

### What's Changed

- **Lean dist tarball.** `.gitattributes` now `export-ignore`s `.ai/`, `.cache/`, `.claude/`, `.github/`, `.idea/`, `AGENTS.md`, `CLAUDE.md`, `CONTRIBUTING.md`, `GEMINI.md`, `RELEASE_NOTES_*.md`, `UPGRADING.md`, dev configs (`phpstan*`, `phpunit.xml.dist`, `pint.json`, `rector.php`, `testbench.yaml`), `tests/`, and repo-scratch files (`index.php`, `snap.php`). Consumers running `composer require --prefer-dist sandermuller/stopwatch` get a substantially smaller tarball with no dev tooling or AI-assistant artifacts. `LICENSE`, `README.md`, `CHANGELOG.md`, and `rendered-stopwatch.png` continue to ship.
- **`stolt/lean-package-validator`** added as a dev dependency for ongoing dist audits (`vendor/bin/lean-package-validator validate --validate-git-archive`).
- **`composer sync-ai` is now safe under `--no-dev`.** Previously the `post-install-cmd` hook unconditionally invoked `vendor/bin/testbench`, breaking `composer install --no-dev` (production / lean-dist) installs with a missing-binary error. The script now skips silently when Testbench isn't installed.
- **Sync-managed skill mirrors gitignored.** `.claude/skills/` and `.github/skills/` are regenerated by `composer sync-ai` on every install; vendor-targeting symlinks in those directories would dangle on GitHub web (no `vendor/` checked in) and in fresh clones before `composer install`. The `.ai/`-targeting symlinks remain tracked since their targets live in the repo.
- **`sandermuller/package-boost`** dev dependency bumped from `^0.10.0` to `^0.11.0`.
- **Historical `CHANGELOG.md` entries compressed.** `v0.5.0`–`v0.9.0` rewritten from storybook-style multi-paragraph prose into terse Keep-a-Changelog format matching `v0.4.x` and earlier (~42% smaller). All public-API claims, breaking-change flags, security-critical defaults, and `Full Changelog` compare links preserved.
- **Bundled `pre-release` skill rewritten.** Refocuses on delegation to the `readme` + `release-notes` skills, adds a bounded vacuous-green CI caveat for path-filtered workflows, tightens the step-7 preflight narrative, and corrects path / class-name drift left over from porting.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.9.0...v0.9.1

## [v0.9.0](https://github.com/SanderMuller/Stopwatch/compare/v0.8.0...v0.9.0) - 2026-05-04

### Added

- Debugbar-style HTML toolbar injected into rendered responses — per-request totals (duration, memory, queries, HTTP) plus a JS-free expanded panel with per-checkpoint deltas, share %, and per-row metrics. Three opt-in tiers via `STOPWATCH_INJECT`: `all` (every HTML response), `route` (only on the `stopwatch.inject` middleware alias), or `attribute` (only on controllers/methods carrying `#[ProfileViaStopwatch]`). Off by default.
- `STOPWATCH_INJECT_ENVIRONMENTS` allow-list (default `local`). Default-deny by environment name because the expanded panel exposes raw SQL with bound values.
- `STOPWATCH_INJECT_POSITION` (`bottom-right` default) and `STOPWATCH_INJECT_SLOW_REQUEST_MS` (`500`) for toolbar placement and the slow-pill threshold.
- `#[ProfileViaStopwatch]` marker attribute (`TARGET_CLASS | TARGET_METHOD`) for the `attribute` mode.

### Notes

- `StopwatchInjectMiddleware` must be appended **before** `StopwatchMiddleware::autoStart()` so it reads aggregates after `finish()` runs. A debug log fires in non-production envs if the order is reversed.
- Hard-disabled under Octane / Swoole (per-process singleton would mix data across requests). Skipped on non-2xx, non-HTML, ajax / Livewire / Inertia / HTMX, missing `</body>`, encoded responses, and streamed responses.
- Injector is byte-oriented (`strripos` + `substr_replace`) so multibyte bodies round-trip cleanly. Idempotent via an `<!--stopwatch-toolbar-->` marker. `Content-Length` / `ETag` / `Last-Modified` are stripped after mutation to avoid cache poisoning.
- The toolbar uses an inline `<style>` block (no external assets, no inline `<script>`). Strict CSP needs `style-src 'unsafe-inline'`.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.8.0...v0.9.0

## [v0.8.0](https://github.com/SanderMuller/Stopwatch/compare/v0.7.0...v0.8.0) - 2026-04-29

### Added

- Exception detail in the run log: `exception_class`, `exception_file`, `exception_line` in frontmatter and a `## Exception` body section with a top-N stack trace (one level of `getPrevious()` rendered as `### Previous`). Off-by-default for messages (`STOPWATCH_LOG_EXCEPTIONS_MESSAGE=false`); trace frame count via `STOPWATCH_LOG_EXCEPTIONS_TRACE_FRAMES` (default `10`).
- Laravel `Context::all()` capture into a `## Context` body section (`STOPWATCH_LOG_COLLECT_CONTEXT=true`). Hidden context is never read. Default policy captures only **scalar** visible keys; arrays/objects require explicit allowlisting.
- Promoted `ctx_<key>` frontmatter fields (configured via `options.context.frontmatter_keys`) so `stopwatch:runs:list` can sort/filter on context. New filter `--ctx key=value` (repeatable, AND-semantics) and `--exception-class=Foo` (suffix-match on the class FQCN).
- `Stopwatch::withTransientContext()` / `Stopwatch::transientContext()` for caller-side capture (e.g. queued jobs that catch their own exceptions). New `Stopwatch::TRANSIENT_EXCEPTION` constant.

### Privacy

- Trace `args` are never persisted regardless of options.
- File paths are normalised to project-relative, `vendor/<package>/...`, or `<external>/<basename>` — host filesystem layout never leaks.
- Exception messages opt-in. When enabled they are byte-capped (`mb_substr`) and maskable via `options.exceptions.mask_message_matching`.
- Per-value cap of 4096 bytes on context body cells (`STOPWATCH_LOG_CONTEXT_VALUE_MAX_BYTES`); promoted `ctx_*` lines capped at 256 chars per value and 2048 bytes total.

### Internal

- New round-trip-safe encoder for promoted scalars: `Context::add('user_code', '01')` round-trips as the string `"01"`, not the int `1`. Existing typed-field decoding is unchanged.
- `RunLogReader::FRONTMATTER_READ_BYTES` bumped from `4096` to `8192` to accommodate ~16 promoted `ctx_*` keys without truncation.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.7.0...v0.8.0

## [v0.7.0](https://github.com/SanderMuller/Stopwatch/compare/v0.6.1...v0.7.0) - 2026-04-29

### Added

- Run log: every finished stopwatch run can be persisted as a markdown file under `storage/stopwatch/runs/<ULID>.md` with a YAML frontmatter header (id, recorded_at, duration_ms, url, method, status, query/HTTP/memory totals, slow flag). Off by default — enable with `STOPWATCH_LOG_RUNS=true`.
- Three artisan commands: `stopwatch:runs:list` (with `--slow`, `--threw`, `--limit`, `--format=json`), `stopwatch:runs:show <id>`, and `stopwatch:runs:clear` (with `--keep=N`, `--days=N`, `--force`).
- `Stopwatch::finalRunTotals()` exposes whole-run totals (including post-finish work). `Stopwatch::checkpoints()` returns an immutable snapshot. `Stopwatch::withRunContext()` / `pushRunContextProvider()` / `resolveRunContext()` for per-run context.
- `RunLog\RunRecorder` interface for custom sinks (S3, Loki, Slack, etc.) wired via `Stopwatch::recordRunsTo(...)`.
- `StopwatchMiddleware` now records runs even when the controller throws — the file is written with `threw: true` and the exception is re-thrown unchanged.

### Configuration knobs

`STOPWATCH_LOG_DIR`, `STOPWATCH_LOG_MIN_DURATION_MS` (default `50`), `STOPWATCH_LOG_MAX_FILES` (`200`), `STOPWATCH_LOG_MAX_AGE_DAYS` (`7`), `STOPWATCH_LOG_DETAIL` (`summary` / `full`), `STOPWATCH_LOG_INCLUDE_BINDINGS` (`false`, PII opt-in), `STOPWATCH_LOG_SKIP_EMPTY` (`true`).

### Notes

- Writes use a tmp-file + atomic `rename()`. Recorder failures are logged via `logger()->warning()` and never propagate.
- The run-log directory is auto-created on first write with a `.gitignore` (`*.md`).
- Notification channel dispatch is now wrapped in `try/catch` — a throwing channel no longer aborts subsequent dispatches inside `finish()`.
- Not supported under Laravel Octane / Swoole. Safe to upgrade from 0.6.x with no code changes.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.6.1...v0.7.0

## [v0.6.1](https://github.com/SanderMuller/Stopwatch/compare/v0.6.0...v0.6.1) - 2026-04-28

### Added

- Claude Code skill at `resources/boost/skills/profile-app/SKILL.md` teaching an AI assistant how and when to reach for `stopwatch()`. Auto-discovered by [`laravel/boost`](https://github.com/laravel/boost) via `vendor/sandermuller/stopwatch/resources/boost/skills/`.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.6.0...v0.6.1

## [v0.6.0](https://github.com/SanderMuller/Stopwatch/compare/v0.5.2...v0.6.0) - 2026-04-28

### Added

- `withHttpTracking()` — captures outbound `Http::` facade calls per checkpoint (count, duration, per-call method/URL/status). Up to 50 call detail rows per checkpoint; query strings stripped from URLs at capture time so secrets don't leak. Falls back to `RequestSending` → response wall-clock when `transferStats` is absent (`Http::fake()`, `ConnectionFailed`). Direct `new GuzzleHttp\Client` instances are not tracked. `STOPWATCH_TRACK_HTTP=true` to enable.
- Per-query SQL + bindings + per-query duration captured by `withQueryTracking()` (capped at 50 per checkpoint).
- Click-to-expand modal for any row — full label, metadata, memory now/Δ/peak, every captured query, every captured HTTP call. Backdrop click / ESC / × closes; one row open at a time.
- `when()` / `unless()` conditional helpers on `Stopwatch` for fluent tracking opt-in chains.
- HTTP totals in the markdown summary (`toMarkdown()`) and the HTML footer.

### Changed

- Per-row chips render as `[icon] count · time` (icon carries meaning) instead of `count<letter> · time`. Zero-count chips are suppressed entirely so quiet rows on a tracking-enabled profile aren't noisy.
- Modal in dark mode is visually elevated above the page surface via dedicated `--sw-modal-*` CSS variables (previously inherited `--sw-bg` / `--sw-text` and blended into the page).
- Backdrop opacity strengthened from `rgba(15,23,42,.55)` to `rgba(0,0,0,.65)`.
- Connection-failed HTTP requests now report their actual elapsed time (recovered from `RequestSending`) instead of `0ms`.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/v0.5.2...v0.6.0

## [v0.5.2](https://github.com/SanderMuller/Stopwatch/compare/0.5.1...v0.5.2) - 2026-04-26

### Internal

- Removed duplicate `[0.5.0]` / `[0.5.1]` sections appended at end-of-file by the auto-changelog workflow when `## [Unreleased]` was present. Removed the empty `[Unreleased]` heading itself so future releases insert at the correct position. No functional or API changes.

**Full Changelog**: https://github.com/SanderMuller/Stopwatch/compare/0.5.1...v0.5.2

## [0.5.1](https://github.com/SanderMuller/Stopwatch/compare/v0.5.0...0.5.1) - 2026-04-26

### Added

- `profile-app` AI skill shipped via `package-boost` to downstream Laravel projects. Activates when developers ask their AI assistant about slow requests, query counts, memory usage, or performance bottlenecks. Auto-synced into `.claude/skills/` and `.github/skills/`.

## [0.5.0](https://github.com/SanderMuller/Stopwatch/compare/v0.4.2...v0.5.0) - 2026-04-26

### Added

- `Stopwatch::toMarkdown()` — markdown summary table covering total duration, per-checkpoint deltas, and per-checkpoint query/memory metrics. The HTML render gains a clipboard button that copies the same output (paste-into-chat / paste-into-bug-report friendly).
- `Stopwatch::formatDuration(float $ms)` — compact human-readable formatter (`3.4ms`, `143ms`, `1.25s`, `1m 5s`). Used internally and exposed as a public helper.
- `StopwatchCheckpointCollection::totals()` — aggregates `queries`, `queryMs`, `memoryDelta` across all checkpoints with `hasQueries` / `hasMemory` flags.
- HTML render: light/dark theme respecting `prefers-color-scheme`, with a header toggle persisted in `localStorage` (`sw-theme`). Toggle hidden when JS is unavailable so email-client output stays graceful.
- HTML render: keyboard-accessible rows and overview-bar segments (`tabindex`, `:focus-visible` parity with `:hover`, `aria-label`). `role="region"` and `aria-label="Stopwatch profile"` on the card root. `@media print` styles for PDF exports.
- HTML render: cumulative query/memory totals in the footer when tracking is enabled. Empty-state message when no checkpoints have been recorded.
- HTML render: themable surfaces exposed as CSS variables on `.sw-stopwatch` for downstream re-skinning.

### Changed

- HTML render redesigned. Each row shows a colored bar + share %, a stacked metric column, inline metadata chips, and a per-row hover/focus tooltip. Slow checkpoints get a tiered red signal based on how many multiples of the slow threshold they exceed. Hovering a row cross-highlights its segment in the overview bar.
- Long-duration display is consistent at unit boundaries — `999.6ms` renders as `1s`, `59.996s` as `1m 0s`, instead of the impossible `1000ms` / `60s` produced by the previous formatter.

### Upgrade notes

`Stopwatch::render()` is unchanged — you'll just see the new card. If you've been overriding the rendered HTML's CSS, see `UPGRADING.md` for the new class names and CSS variables.

## [0.4.2](https://github.com/SanderMuller/Stopwatch/compare/v0.4.1...v0.4.2) - 2026-03-24

### Added

- Laravel Debugbar integration: checkpoint timings appear as a timeline tab with a duration badge when `barryvdh/laravel-debugbar` is installed.
- Slow-stopwatch notifications via `notifyIfSlowerThan()` and a pluggable `StopwatchNotificationChannel` interface (`LogChannel`, `MailChannel`, or custom).
- `MailChannel` for emailing the stopwatch's HTML report when the configured threshold is exceeded.

### Changed

- Pint and CI workflow updates.

## [0.4.1](https://github.com/SanderMuller/Stopwatch/compare/v0.4.0...v0.4.1) - 2026-03-22

### Added

- Memory tracking via `withMemoryTracking()` — captures usage, delta, and peak per checkpoint.
- Query tracking via `withQueryTracking()` — captures count and total time per checkpoint via Laravel's query event.
- `StopwatchMiddleware` that adds a `Server-Timing` header to responses, with an `autoStart()` variant.
- Laravel 13 support.

## [0.4.0](https://github.com/SanderMuller/Stopwatch/compare/v0.3.5...v0.4.0) - 2026-03-22

### Changed

- **BREAKING**: `finish()` no longer adds a synthetic "Ended StopWatch" checkpoint. Only checkpoints you explicitly create are included. The tail time is still surfaced in the HTML footer and via `timeSinceLastCheckpointReadable()`.
- **BREAKING**: `lastCheckpointFormatted()` now includes metadata when present, e.g. `[3ms / 10ms] Label (queries=5)`.
- **BREAKING**: `Stopwatch` constructor is now private — use `Stopwatch::new()` or the `stopwatch()` helper.

## [0.3.5](https://github.com/SanderMuller/Stopwatch/compare/v0.3.4...v0.3.5) - 2025-09-21

### Fixed

- `timeSinceStopwatchStart` calculation for the first checkpoint.

## [0.3.4](https://github.com/SanderMuller/Stopwatch/compare/v0.3.3...v0.3.4) - 2025-09-21

### Changed

- Test improvements.

## [0.3.3](https://github.com/SanderMuller/Stopwatch/compare/v0.3.2...v0.3.3) - 2025-09-19

### Fixed

- `stopwatch()->log()` not honoring the requested log level.

## [0.3.2](https://github.com/SanderMuller/Stopwatch/compare/v0.3.1...v0.3.2) - 2025-09-19

### Added

- Additional tests covering the new helper API.

## [0.3.1](https://github.com/SanderMuller/Stopwatch/compare/v0.3.0...v0.3.1) - 2025-09-15

### Fixed

- Minor fixes following the 0.3.0 release.

## [0.3.0](https://github.com/SanderMuller/Stopwatch/compare/v0.2.0...v0.3.0) - 2025-09-15

### Added

- `stopwatch()` global helper (Laravel) for ergonomic access to a scoped stopwatch.
- `stopwatch()->log()` shortcut for emitting a single checkpoint to the log.
- Configurable output modes (`Silent`, `Log`, `Stderr`, `Dump`) via `outputTo()`.

### Changed

- **BREAKING**: `Stopwatch::start()` is replaced by `stopwatch()->start()` (or `Stopwatch::new()->start()` if you prefer not to use the helper).
- PHP 8.3 minimum.

## [0.2.0](https://github.com/SanderMuller/Stopwatch/compare/v0.1.8...v0.2.0) - 2025-02-24

### Added

- Laravel 12 support.

## [0.1.8](https://github.com/SanderMuller/Stopwatch/compare/v0.1.7...v0.1.8) - 2025-01-05

### Changed

- Enabled all Rector rules and applied resulting refactors.

## [0.1.7](https://github.com/SanderMuller/Stopwatch/compare/v0.1.6...v0.1.7) - 2024-10-13

### Fixed

- PHPStan array type annotations.

## [0.1.6](https://github.com/SanderMuller/Stopwatch/compare/v0.1.5...v0.1.6) - 2024-10-13

### Changed

- Dependency bumps.

## [0.1.5](https://github.com/SanderMuller/Stopwatch/compare/v0.1.4...v0.1.5) - 2024-10-07

### Changed

- Dependency bumps (`tomasvotruba/type-coverage` widened range).

## [0.1.4](https://github.com/SanderMuller/Stopwatch/compare/v0.1.3...v0.1.4) - 2024-08-24

### Fixed

- Carbon 3 compatibility regression.

## [0.1.3](https://github.com/SanderMuller/Stopwatch/compare/v0.1.2...v0.1.3) - 2024-07-30

### Added

- Carbon 3 support.

### Fixed

- PHP 8.2 compatibility regression.

## [0.1.2](https://github.com/SanderMuller/Stopwatch/compare/v0.1.1...v0.1.2) - 2024-06-21

### Changed

- Accept a wider range of metadata values (any scalar or `Stringable`).

## [0.1.1](https://github.com/SanderMuller/Stopwatch/compare/v0.1.0...v0.1.1) - 2024-06-21

### Fixed

- Metadata array key docblock type.

## [0.1.0](https://github.com/SanderMuller/Stopwatch/compare/v0.0.4...v0.1.0) - 2024-06-21

### Added

- PHP 8.2 support.

## [0.0.4](https://github.com/SanderMuller/Stopwatch/compare/v0.0.3...v0.0.4) - 2024-06-20

### Changed

- README updates.

## [0.0.3](https://github.com/SanderMuller/Stopwatch/compare/v0.0.2...v0.0.3) - 2024-06-20

### Added

- `symfony/var-dumper` dependency.

### Fixed

- Laravel 10 compatibility.

## [0.0.2](https://github.com/SanderMuller/Stopwatch/compare/v0.0.1...v0.0.2) - 2024-06-20

### Fixed

- `composer.json` metadata.

## [0.0.1](https://github.com/SanderMuller/Stopwatch/releases/tag/v0.0.1) - 2024-06-20

### Added

- Initial release: `Stopwatch` with checkpoints, total/per-checkpoint timing, HTML render, and serialization (`toArray`, `toJson`).
