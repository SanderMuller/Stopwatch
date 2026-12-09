<?php declare(strict_types=1);

namespace SanderMuller\Stopwatch;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Exception;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Conditionable;
use SanderMuller\Stopwatch\Notifications\StopwatchNotificationChannel;
use SanderMuller\Stopwatch\RunLog\CheckpointListener;
use SanderMuller\Stopwatch\RunLog\PathRelativiser;
use SanderMuller\Stopwatch\RunLog\RunEndReason;
use Stringable;

/**
 * @phpstan-import-type CheckpointArray from StopwatchCheckpoint
 *
 * @implements Arrayable<string, mixed>
 * @phpstan-ignore complexity.classLike
 */
final class Stopwatch implements Arrayable, Htmlable, Jsonable, Stringable
{
    use Conditionable;

    private ?CarbonImmutable $startTime = null;

    private ?CarbonImmutable $endTime = null;

    private ?int $startHrtime = null;

    private ?int $endHrtime = null;

    private ?int $lastCheckpointHrtime = null;

    private StopwatchCheckpointCollection $checkpoints;

    private int $slowCheckpointThresholdMs = 50;

    private StopwatchOutput $output = StopwatchOutput::Silent;

    private ?string $logLevel = null;

    private bool $trackingQueries = false;

    private bool $queryListenerRegistered = false;

    private int $queryCount = 0;

    private float $queryDurationMs = 0;

    /** @var list<array{sql: string, bindings: array<array-key, mixed>, durationMs: float}> */
    private array $queryCalls = [];

    /** Cap on stored per-checkpoint query detail rows; the count + total time still reflect every query. */
    private const int QUERY_CALL_DETAIL_CAP = 50;

    private bool $trackingMemory = false;

    private int $lastMemoryUsage = 0;

    private bool $trackingHttp = false;

    private bool $httpListenerRegistered = false;

    private int $httpCount = 0;

    private float $httpDurationMs = 0;

    /** @var list<array{method: string, url: string, status: int, durationMs: float}> */
    private array $httpCalls = [];

    /**
     * Per-request hrtime stamps keyed by spl_object_id of the Request, used to recover
     * elapsed time on ConnectionFailed (which carries no transferStats).
     *
     * @var array<int, int>
     */
    private array $httpRequestStarts = [];

    /** Cap on stored per-checkpoint HTTP call detail rows; the count + total time still reflect every call. */
    private const int HTTP_CALL_DETAIL_CAP = 50;

    /** @var array<StopwatchNotificationChannel|class-string<StopwatchNotificationChannel>> */
    private array $notificationChannels = [];

    private ?float $notifyThresholdMs = null;

    private bool $enabled = true;

    /**
     * Whole-run accumulators. Unlike {@see $queryCount} / {@see $httpCount} (which reset every checkpoint),
     * these track totals across the entire run from {@see reset()} to {@see finish()} so the run log can
     * report work that happened after the last checkpoint. They are not exposed via {@see toMarkdown()} —
     * see {@see finalRunTotals()}.
     */
    private int $totalQueryCount = 0;

    private float $totalQueryDurationMs = 0;

    private int $totalHttpCount = 0;

    private float $totalHttpDurationMs = 0;

    private int $totalMemoryDelta = 0;

    private ?int $runStartMemory = null;

    /** @var list<RunLog\RunRecorder> */
    private array $runRecorders = [];

    /** @var list<CheckpointListener> */
    private array $checkpointListeners = [];

    /** Created lazily by {@see runId()}, so standalone use never needs symfony/uid. */
    private ?string $runId = null;

    private bool $showLocations = false;

    /** @var array<string, scalar|null> */
    private array $runContext = [];

    /** @var list<callable(self): array<string, scalar|null>> */
    private array $contextProviders = [];

    /**
     * Transient (object-bearing) per-run state — pass-through channel between callers
     * and recorders for values that are not safe to persist directly via {@see $runContext}
     * (which is constrained to scalars to keep the run-log frontmatter parser simple).
     *
     * Cleared on {@see reset()} and at the end of {@see finish()} (same lifecycle as {@see $runContext}).
     *
     * @var array<string, mixed>
     */
    private array $transientContext = [];

    /** Magic-string-free key for the captured exception; used by middleware + recorders. */
    public const string TRANSIENT_EXCEPTION = 'exception';

    private function __construct(
        private readonly Clock $clock = new SystemClock(),
    ) {
        $this->checkpoints = StopwatchCheckpointCollection::empty();
    }

    public static function new(?Clock $clock = null): self
    {
        return new self($clock ?? new SystemClock());
    }

    public function enable(): self
    {
        $this->enabled = true;

        return $this;
    }

    public function disable(): self
    {
        $this->enabled = false;

        return $this;
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function start(): self
    {
        return $this->reset();
    }

    public function restart(): self
    {
        return $this->reset();
    }

    public function reset(): self
    {
        if (! $this->enabled) {
            return $this;
        }

        if ($this->startHrtime !== null && $this->endHrtime === null) {
            $this->notifyRunEnd(RunEndReason::Restarted);
        }

        $this->clearRunState();

        $this->startTime = $this->clock->now();
        $this->startHrtime = $this->clock->hrtime();

        if ($this->trackingMemory) {
            $this->lastMemoryUsage = memory_get_usage();
            $this->runStartMemory = $this->lastMemoryUsage;
        }

        return $this;
    }

    /**
     * Ends the run without recording it or notifying listeners, and starts no new one.
     * Use it only for a run without checkpoints.
     *
     * @internal Auto lifecycle drops runs that reached no checkpoint.
     */
    public function discard(): self
    {
        if (! $this->enabled) {
            return $this;
        }

        $this->clearRunState();

        $this->startTime = null;
        $this->startHrtime = null;

        return $this;
    }

    private function clearRunState(): void
    {
        $this->runId = null;

        $this->checkpoints = StopwatchCheckpointCollection::empty();

        $this->endTime = null;
        $this->endHrtime = null;

        $this->lastCheckpointHrtime = null;

        $this->queryCount = 0;
        $this->queryDurationMs = 0;
        $this->queryCalls = [];

        $this->httpCount = 0;
        $this->httpDurationMs = 0;
        $this->httpCalls = [];
        $this->httpRequestStarts = [];

        $this->totalQueryCount = 0;
        $this->totalQueryDurationMs = 0;
        $this->totalHttpCount = 0;
        $this->totalHttpDurationMs = 0;
        $this->totalMemoryDelta = 0;
        $this->runStartMemory = null;

        $this->runContext = [];
        $this->transientContext = [];
    }

    public function startTime(): ?CarbonImmutable
    {
        return $this->startTime;
    }

    public function started(): bool
    {
        return $this->startHrtime !== null;
    }

    public function ended(): bool
    {
        return $this->endHrtime !== null;
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    public function checkpoint(string $label, ?array $metadata = null, ?StopwatchOutput $output = null, ?string $logLevel = null): self
    {
        return $this->recordCheckpoint($label, $metadata, $output, $logLevel, probe: false);
    }

    /**
     * A temporary debug checkpoint. Records like {@see checkpoint()}, flagged as a
     * probe so it can be found and removed (`stopwatch()->probe(`, or the opt-in
     * PHPStan rule) before committing.
     *
     * @param array<array-key, mixed>|null $metadata
     */
    public function probe(string $label, ?array $metadata = null): self
    {
        return $this->recordCheckpoint($label, $metadata, null, null, probe: true);
    }

    /**
     * The ULID of the active or last run, or null before the first start.
     */
    public function runId(): ?string
    {
        if ($this->startHrtime === null) {
            return null;
        }

        return $this->runId ??= (string) Str::ulid();
    }

    /**
     * @internal Wiring for the debug stream. Listeners survive {@see reset()}.
     */
    public function addCheckpointListener(CheckpointListener $listener): self
    {
        $this->checkpointListeners[] = $listener;

        return $this;
    }

    /**
     * @internal Debug mode turns this on.
     */
    public function showLocations(): self
    {
        $this->showLocations = true;

        return $this;
    }

    public function __destruct()
    {
        if ($this->enabled && $this->startHrtime !== null && $this->endHrtime === null) {
            $this->notifyRunEnd(RunEndReason::Shutdown);
        }
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    private function recordCheckpoint(string $label, ?array $metadata, ?StopwatchOutput $output, ?string $logLevel, bool $probe): self
    {
        if (! $this->enabled || $this->ended()) {
            return $this;
        }

        $startHrtime = $this->ensureStarted();
        $nowHrtime = $this->clock->hrtime();
        $now = $this->clock->now();

        $timeSinceLastCheckpointMs = ($nowHrtime - ($this->lastCheckpointHrtime ?? $startHrtime)) / 1_000_000;
        $timeSinceStopwatchStartMs = ($nowHrtime - $startHrtime) / 1_000_000;

        $this->lastCheckpointHrtime = $nowHrtime;

        [$queryMetrics, $memoryMetrics, $httpMetrics] = $this->trackedMetrics();

        $this->checkpoints->addCheckpoint(
            label: $label,
            metadata: $metadata,
            timeSinceLastCheckpointMs: $timeSinceLastCheckpointMs,
            timeSinceStopwatchStartMs: $timeSinceStopwatchStartMs,
            time: $now,
            queryCount: $queryMetrics['queries'] ?? null,
            queryTimeMs: $queryMetrics['query_time_ms'] ?? null,
            memoryUsage: $memoryMetrics['memory_usage'] ?? null,
            memoryDelta: $memoryMetrics['memory_delta'] ?? null,
            memoryPeak: $memoryMetrics['memory_peak'] ?? null,
            httpCount: $httpMetrics['count'] ?? null,
            httpTimeMs: $httpMetrics['time_ms'] ?? null,
            httpCalls: $httpMetrics['calls'] ?? null,
            queryCalls: $queryMetrics['calls'] ?? null,
            probe: $probe,
            location: $this->callerLocation(),
        );

        $this->notifyCheckpoint();

        if (($output ?? $this->output) !== StopwatchOutput::Silent) {
            $this->emitCheckpoint(
                metadata: $metadata,
                output: $output,
                logLevel: $logLevel,
            );
        }

        return $this;
    }

    /**
     * Auto-start on the first checkpoint; returns the run's start hrtime.
     */
    private function ensureStarted(): int
    {
        if (! $this->started()) {
            $this->start();
        }

        if ($this->startHrtime === null) {
            throw new Exception('Stopwatch has not been started properly.');
        }

        return $this->startHrtime;
    }

    /**
     * @return array{0: array{queries: int, query_time_ms: float, calls: list<array{sql: string, bindings: array<array-key, mixed>, durationMs: float}>}|null, 1: array{memory_usage: int, memory_delta: int, memory_peak: int}|null, 2: array{count: int, time_ms: float, calls: list<array{method: string, url: string, status: int, durationMs: float}>}|null}
     */
    private function trackedMetrics(): array
    {
        return [
            $this->trackingQueries ? $this->collectQueryMetrics() : null,
            $this->trackingMemory ? $this->collectMemoryMetrics() : null,
            $this->trackingHttp ? $this->collectHttpMetrics() : null,
        ];
    }

    /**
     * The first stack frame outside this package's `src/`, as `path:line`.
     */
    private function callerLocation(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8) as $frame) {
            $file = $frame['file'] ?? null;

            if ($file !== null && ! str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR)) {
                return PathRelativiser::relativise($file) . ':' . ($frame['line'] ?? 0);
            }
        }

        return null;
    }

    private function notifyCheckpoint(): void
    {
        $checkpoint = $this->checkpoints->lastCheckpoint();

        if (! $checkpoint instanceof StopwatchCheckpoint) {
            return;
        }

        foreach ($this->checkpointListeners as $checkpointListener) {
            try {
                $checkpointListener->onCheckpoint($this, $checkpoint);
            } catch (\Throwable $e) {
                $this->logDispatchFailure('Stopwatch checkpoint listener failed', $e);
            }
        }
    }

    private function notifyRunEnd(RunEndReason $reason): void
    {
        foreach ($this->checkpointListeners as $checkpointListener) {
            try {
                $checkpointListener->onRunEnd($this, $reason);
            } catch (\Throwable $e) {
                $this->logDispatchFailure('Stopwatch checkpoint listener failed', $e);
            }
        }
    }

    /**
     * The interval that led up to the last checkpoint, which stays fixed once that
     * checkpoint is recorded. Before the first checkpoint, the run duration so far.
     * For the time spent after the last checkpoint, use {@see timeSinceLastCheckpointReadable()}.
     */
    public function timeSinceLastCheckpoint(): CarbonInterval
    {
        // A copy: CarbonInterval is mutable, and the checkpoint's own value must not change.
        return $this->checkpoints->lastCheckpoint()?->timeSinceLastCheckpoint->copy() ?? $this->totalRunDuration();
    }

    /**
     * @alias
     * @param array<array-key, mixed>|null $metadata
     * @see self::checkpoint()
     */
    public function lap(string $label, ?array $metadata = null, ?StopwatchOutput $output = null, ?string $logLevel = null): self
    {
        return $this->checkpoint(
            label: $label,
            metadata: $metadata,
            output: $output,
            logLevel: $logLevel,
        );
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    public function log(string $label, ?string $level = null, ?array $metadata = null): self
    {
        return $this->checkpoint(
            label: $label,
            metadata: $metadata,
            output: StopwatchOutput::Log,
            logLevel: $level,
        );
    }

    public function outputTo(StopwatchOutput $output, ?string $logLevel = null): self
    {
        $this->output = $output;

        if ($logLevel !== null) {
            $this->logLevel = $logLevel;
        }

        return $this;
    }

    public function setLogLevel(?string $level): self
    {
        $this->logLevel = $level;

        return $this;
    }

    public function withQueryTracking(): self
    {
        if (! $this->enabled) {
            return $this;
        }

        if (! class_exists(QueryExecuted::class) || ! app()->bound(DatabaseManager::class)) {
            throw new Exception('Query tracking requires illuminate/database. Install it via: composer require illuminate/database');
        }

        $this->trackingQueries = true;
        $this->queryCount = 0;
        $this->queryDurationMs = 0;
        $this->queryCalls = [];

        if (! $this->queryListenerRegistered) {
            $this->queryListenerRegistered = true;

            app(DatabaseManager::class)->connection()->listen($this->recordQuery(...));
        }

        return $this;
    }

    public function withMemoryTracking(): self
    {
        if (! $this->enabled) {
            return $this;
        }

        $this->trackingMemory = true;
        $this->lastMemoryUsage = memory_get_usage();

        $this->runStartMemory ??= $this->lastMemoryUsage;

        return $this;
    }

    /**
     * Track outbound HTTP requests made through Laravel's `Http::` facade. Direct
     * `new GuzzleHttp\Client` calls bypass the event dispatcher and will NOT be
     * captured — same limitation as Laravel Telescope.
     */
    public function withHttpTracking(): self
    {
        if (! $this->enabled) {
            return $this;
        }

        if (! class_exists(ResponseReceived::class) || ! app()->bound(Dispatcher::class)) {
            throw new Exception('HTTP tracking requires illuminate/http and a Laravel application container. Install it via: composer require illuminate/http');
        }

        $this->trackingHttp = true;
        $this->httpCount = 0;
        $this->httpDurationMs = 0;
        $this->httpCalls = [];
        $this->httpRequestStarts = [];

        if (! $this->httpListenerRegistered) {
            $this->httpListenerRegistered = true;
            $this->registerHttpListeners();
        }

        return $this;
    }

    private function registerHttpListeners(): void
    {
        $dispatcher = app(Dispatcher::class);

        $dispatcher->listen(RequestSending::class, $this->onHttpRequestSending(...));
        $dispatcher->listen(ResponseReceived::class, $this->onHttpResponseReceived(...));
        $dispatcher->listen(ConnectionFailed::class, $this->onHttpConnectionFailed(...));
    }

    private function recordQuery(QueryExecuted $query): void
    {
        if (! $this->enabled || ! $this->trackingQueries || $this->ended()) {
            return;
        }

        // QueryExecuted allows a null time. A query without one counts as 0 ms.
        $durationMs = $query->time ?? 0.0;

        $this->queryCount++;
        $this->queryDurationMs += $durationMs;
        $this->totalQueryCount++;
        $this->totalQueryDurationMs += $durationMs;

        if (count($this->queryCalls) < self::QUERY_CALL_DETAIL_CAP) {
            $this->queryCalls[] = [
                'sql' => $query->sql,
                'bindings' => $query->connection->prepareBindings($query->bindings),
                'durationMs' => $durationMs,
            ];
        }
    }

    private function onHttpRequestSending(RequestSending $event): void
    {
        if ($this->shouldRecordHttp()) {
            $this->httpRequestStarts[spl_object_id($event->request)] = $this->clock->hrtime();
        }
    }

    private function onHttpResponseReceived(ResponseReceived $event): void
    {
        if (! $this->shouldRecordHttp()) {
            return;
        }

        // Prefer Guzzle's transferStats (Telescope's pattern); fall back to wall-clock from RequestSending
        // when transferStats is missing (e.g. Http::fake()) or zero (under tests with FakeClock).
        $transferMs = $this->resolveTransferTimeMs($event->response);
        $durationMs = $transferMs > 0
            ? $transferMs
            : $this->consumeRequestStartElapsedMs($event->request);

        $this->recordHttpCall(
            method: $event->request->method(),
            url: $this->stripUrlQueryString($event->request->url()),
            status: $event->response->status(),
            durationMs: $durationMs,
        );
    }

    private function onHttpConnectionFailed(ConnectionFailed $event): void
    {
        if (! $this->shouldRecordHttp()) {
            return;
        }

        $this->recordHttpCall(
            method: $event->request->method(),
            url: $this->stripUrlQueryString($event->request->url()),
            status: 0,
            durationMs: $this->consumeRequestStartElapsedMs($event->request),
        );
    }

    private function shouldRecordHttp(): bool
    {
        return $this->enabled && $this->trackingHttp && ! $this->ended();
    }

    private function resolveTransferTimeMs(HttpResponse $response): float
    {
        $seconds = $response->transferStats?->getTransferTime() ?? 0.0;

        return floor($seconds * 1000);
    }

    /**
     * Match a response/failure event back to its RequestSending start hrtime by spl_object_id;
     * returns 0.0 if the start wasn't recorded (e.g. the request fired before withHttpTracking()
     * was enabled).
     */
    private function consumeRequestStartElapsedMs(Request $request): float
    {
        $key = spl_object_id($request);
        $startedAt = $this->httpRequestStarts[$key] ?? null;
        unset($this->httpRequestStarts[$key]);

        if ($startedAt === null) {
            return 0.0;
        }

        return ($this->clock->hrtime() - $startedAt) / 1_000_000;
    }

    /**
     * Strip the `?query=string` portion of a URL at capture time so secrets in URLs (api tokens,
     * session ids) don't leak through `toArray()` / `toJson()` / notifications. The HTML render
     * already redacted these for display, but downstream consumers got the raw URL.
     */
    private function stripUrlQueryString(string $url): string
    {
        $pos = strpos($url, '?');

        return $pos === false ? $url : substr($url, 0, $pos);
    }

    private function recordHttpCall(string $method, string $url, int $status, float $durationMs): void
    {
        $this->httpCount++;
        $this->httpDurationMs += $durationMs;
        $this->totalHttpCount++;
        $this->totalHttpDurationMs += $durationMs;

        if (count($this->httpCalls) < self::HTTP_CALL_DETAIL_CAP) {
            $this->httpCalls[] = [
                'method' => $method,
                'url' => $url,
                'status' => $status,
                'durationMs' => $durationMs,
            ];
        }
    }

    /**
     * @return array{memory_usage: int, memory_delta: int, memory_peak: int}
     */
    private function collectMemoryMetrics(): array
    {
        $currentMemory = memory_get_usage();
        $delta = $currentMemory - $this->lastMemoryUsage;
        $this->lastMemoryUsage = $currentMemory;

        return [
            'memory_usage' => $currentMemory,
            'memory_delta' => $delta,
            'memory_peak' => memory_get_peak_usage(),
        ];
    }

    /**
     * @return array{queries: int, query_time_ms: float, calls: list<array{sql: string, bindings: array<array-key, mixed>, durationMs: float}>}
     */
    private function collectQueryMetrics(): array
    {
        $metrics = [
            'queries' => $this->queryCount,
            'query_time_ms' => round($this->queryDurationMs, 1),
            'calls' => $this->queryCalls,
        ];

        $this->queryCount = 0;
        $this->queryDurationMs = 0;
        $this->queryCalls = [];

        return $metrics;
    }

    /**
     * @return array{count: int, time_ms: float, calls: list<array{method: string, url: string, status: int, durationMs: float}>}
     */
    private function collectHttpMetrics(): array
    {
        $metrics = [
            'count' => $this->httpCount,
            'time_ms' => round($this->httpDurationMs, 1),
            'calls' => $this->httpCalls,
        ];

        $this->httpCount = 0;
        $this->httpDurationMs = 0;
        $this->httpCalls = [];
        // Don't clear $httpRequestStarts here — pool/async requests may be in-flight across the checkpoint
        // and we still need their RequestSending hrtime when the response/failure event arrives. Stale
        // entries are cleared on reset() (i.e. next start()/restart()), which fires per request in
        // typical Laravel use, so orphan accumulation is bounded.

        return $metrics;
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    private function emitCheckpoint(?array $metadata, ?StopwatchOutput $output = null, ?string $logLevel = null): void
    {
        /** @noinspection ForgottenDebugOutputInspection */
        match ($output ?? $this->output) {
            StopwatchOutput::Log => logger()->log($logLevel ?? $this->logLevel ?? 'debug', $this->lastCheckpointFormatted(), $metadata ?? []),
            StopwatchOutput::Stderr => fprintf(STDERR, "  %s\n", $this->lastCheckpointFormatted()),
            StopwatchOutput::Dump => $metadata === null || $metadata === [] ? dump($this->lastCheckpointFormatted()) : dump($this->lastCheckpointFormatted(), $metadata),
            StopwatchOutput::Silent => null,
        };
    }

    public function lastCheckpointFormatted(): string
    {
        return $this->checkpoints->lastCheckpoint()?->formattedPlainText() ?? '';
    }

    public function render(): HtmlString
    {
        return new HtmlString($this->toHtml());
    }

    public function slowCheckpointThreshold(int $ms): self
    {
        $this->slowCheckpointThresholdMs = $ms;

        return $this;
    }

    /**
     * Wrap a closure and create a checkpoint after execution.
     *
     * @template TReturn
     * @param (callable(): TReturn) $callback
     * @param array<array-key, mixed>|null $metadata
     * @return TReturn
     */
    public function measure(string $label, callable $callback, ?array $metadata = null, ?StopwatchOutput $output = null, ?string $logLevel = null): mixed
    {
        if (! $this->enabled) {
            return $callback();
        }

        if (! $this->started()) {
            $this->start();
        }

        $result = $callback();

        $this->checkpoint(
            label: $label,
            metadata: $metadata,
            output: $output,
            logLevel: $logLevel,
        );

        return $result;
    }

    public function finish(): self
    {
        if (! $this->enabled || $this->startHrtime === null || $this->endHrtime !== null) {
            return $this;
        }

        $this->endTime = $this->clock->now();
        $this->endHrtime = $this->clock->hrtime();

        $this->finaliseTotals();
        $this->notifyRunEnd(RunEndReason::Finished);

        // Recorders run BEFORE notifications. A throwing notification channel must
        // never prevent persistence of the run-log file; both phases swallow errors.
        $this->safeDispatchRunRecorders();
        $this->safeDispatchNotifications();

        // Clear per-run context AFTER dispatch so providers + manually-set context
        // both reach the recorder, then a fresh run starts with no leftover state.
        $this->runContext = [];
        $this->transientContext = [];

        return $this;
    }

    /**
     * Close out whole-run accumulators that can only be measured at finish() time.
     * Called once per run from {@see finish()} before any dispatch.
     */
    private function finaliseTotals(): void
    {
        if ($this->trackingMemory && $this->runStartMemory !== null) {
            $this->totalMemoryDelta = memory_get_usage() - $this->runStartMemory;
        }
    }

    private function safeDispatchRunRecorders(): void
    {
        if ($this->runRecorders === []) {
            return;
        }

        $context = $this->resolveRunContext();

        foreach ($this->runRecorders as $runRecorder) {
            try {
                $runRecorder->record($this, $context);
            } catch (\Throwable $e) {
                $this->logDispatchFailure('Stopwatch run recorder failed', $e);
            }
        }
    }

    private function safeDispatchNotifications(): void
    {
        if ($this->notifyThresholdMs === null || $this->notificationChannels === [] || $this->startHrtime === null || $this->endHrtime === null) {
            return;
        }

        $totalMs = ($this->endHrtime - $this->startHrtime) / 1_000_000;

        if ($totalMs < $this->notifyThresholdMs) {
            return;
        }

        // Channels may call toLog()/toHtml() which call finish() — this is safe
        // because endHrtime is already set, so finish() will no-op.
        foreach ($this->notificationChannels as $notificationChannel) {
            $this->notifyChannel($notificationChannel);
        }
    }

    /**
     * @param StopwatchNotificationChannel|class-string<StopwatchNotificationChannel> $notificationChannel
     */
    private function notifyChannel(StopwatchNotificationChannel|string $notificationChannel): void
    {
        try {
            if (is_string($notificationChannel)) {
                $notificationChannel = app($notificationChannel);
            }

            $notificationChannel->notify($this);
        } catch (\Throwable $throwable) {
            $this->logDispatchFailure('Stopwatch notification channel failed', $throwable);
        }
    }

    private function logDispatchFailure(string $message, \Throwable $e): void
    {
        try {
            if (function_exists('logger')) {
                logger()->warning($message . ': ' . $e->getMessage(), ['exception' => $e]);
            }
        } catch (\Throwable) {
            // logger unavailable — swallow rather than break the request.
        }
    }

    /**
     * @alias
     * @see self::finish()
     */
    public function stop(): self
    {
        return $this->finish();
    }

    /**
     * @alias
     * @see self::finish()
     */
    public function end(): self
    {
        return $this->finish();
    }

    public function totalRunDuration(): CarbonInterval
    {
        if ($this->startHrtime === null) {
            return CarbonInterval::milliseconds(0)->cascade();
        }

        $endHrtime = $this->endHrtime ?? $this->clock->hrtime();
        $ms = ($endHrtime - $this->startHrtime) / 1_000_000;

        return CarbonInterval::milliseconds($ms)->cascade();
    }

    public function totalRunDurationReadable(): string
    {
        return self::formatDuration($this->totalRunDuration()->totalMilliseconds);
    }

    /**
     * Snapshot of the recorded checkpoints in order.
     *
     * Returns an array (not the underlying mutable {@see StopwatchCheckpointCollection})
     * so consumers cannot push/replace items behind our back. Each element is itself a
     * `final readonly` {@see StopwatchCheckpoint}.
     *
     * @return list<StopwatchCheckpoint>
     */
    public function checkpoints(): array
    {
        return array_values($this->checkpoints->all());
    }

    /**
     * Whole-run totals captured at finish() time. Includes all work since reset(),
     * not just work attributed to checkpoints. Run log writers consume this; toMarkdown()
     * does not — its body still shows per-checkpoint deltas exactly as before.
     *
     * Memory delta is end-minus-start across the whole run (only available when memory
     * tracking is enabled before finish()). Query/HTTP totals are null when their
     * respective tracking is disabled.
     *
     * @return array{
     *     duration_ms: float,
     *     checkpoints: int,
     *     queries_total: int|null,
     *     query_ms_total: float|null,
     *     http_total: int|null,
     *     http_ms_total: float|null,
     *     memory_delta_bytes: int|null,
     *     slow_threshold_ms: int,
     *     exceeds_slow_threshold: bool,
     * }
     */
    public function finalRunTotals(): array
    {
        $durationMs = $this->totalRunDuration()->totalMilliseconds;

        return [
            'duration_ms' => $durationMs,
            'checkpoints' => $this->checkpoints->count(),
            'queries_total' => $this->trackingQueries ? $this->totalQueryCount : null,
            'query_ms_total' => $this->trackingQueries ? round($this->totalQueryDurationMs, 1) : null,
            'http_total' => $this->trackingHttp ? $this->totalHttpCount : null,
            'http_ms_total' => $this->trackingHttp ? round($this->totalHttpDurationMs, 1) : null,
            'memory_delta_bytes' => $this->trackingMemory ? $this->totalMemoryDelta : null,
            'slow_threshold_ms' => $this->slowCheckpointThresholdMs,
            'exceeds_slow_threshold' => $durationMs >= $this->slowCheckpointThresholdMs,
        ];
    }

    /**
     * Compact human-readable duration. Scales unit so long profiles read clearly.
     *   3.4 → "3.4ms", 142.7 → "143ms", 1247 → "1.25s", 65000 → "1m 5s"
     */
    public static function formatDuration(float $ms): string
    {
        // Boundaries account for the rounding the next unit will apply: e.g. 999.6ms rounds
        // to "1000ms" within the ms branch, so we promote it to seconds (and similarly for
        // 59_995ms+ which would round up to "60s" within the seconds branch).
        if ($ms >= 59_995) {
            $totalSeconds = (int) round($ms / 1000);
            $minutes = intdiv($totalSeconds, 60);
            $seconds = $totalSeconds % 60;

            return $minutes . 'm ' . $seconds . 's';
        }

        if ($ms >= 999.5) {
            return round($ms / 1000, 2) . 's';
        }

        if ($ms >= 99.95) {
            return (int) round($ms) . 'ms';
        }

        return round($ms, 1) . 'ms';
    }

    /**
     * The time spent after the last checkpoint, up to now or to the end of the run.
     * Before the first checkpoint, the run duration so far. This is a different
     * interval from {@see timeSinceLastCheckpoint()}.
     */
    public function timeSinceLastCheckpointReadable(): string
    {
        if ($this->lastCheckpointHrtime === null) {
            return $this->totalRunDurationReadable();
        }

        $endHrtime = $this->endHrtime ?? $this->clock->hrtime();

        return self::formatDuration(($endHrtime - $this->lastCheckpointHrtime) / 1_000_000);
    }

    public function dd(mixed ...$args): never
    {
        $this->finish();

        $this->dump(...$args);

        /** @noinspection ForgottenDebugOutputInspection */
        dd();
    }

    public function dump(mixed ...$args): self
    {
        /** @noinspection ForgottenDebugOutputInspection */
        dump($this, ...$args);

        return $this;
    }

    /**
     * Write a plain-text phase profile to stderr.
     *
     * Output format:
     *   [3ms / 3ms] Validation
     *   [25ms / 28ms] DB inserts
     *   Total: 28ms
     */
    public function toStderr(?string $title = null): self
    {
        $this->finish();

        if ($title !== null) {
            fprintf(STDERR, "%s\n", $title);
        }

        foreach ($this->checkpoints as $checkpoint) {
            fprintf(STDERR, "  %s\n", $checkpoint->formattedPlainText());
        }

        fprintf(STDERR, "  Total: %s\n", $this->totalRunDurationReadable());

        return $this;
    }

    /**
     * @param array<StopwatchNotificationChannel|class-string<StopwatchNotificationChannel>> $channels
     */
    public function notifyUsing(array $channels): self
    {
        $this->notificationChannels = $channels;

        return $this;
    }

    public function notifyIfSlowerThan(int|CarbonInterval $threshold): self
    {
        $this->notifyThresholdMs = $threshold instanceof CarbonInterval
            ? $threshold->totalMilliseconds
            : (float) $threshold;

        return $this;
    }

    /**
     * Replace the current set of run-log recorders. Pass no arguments to disable.
     * Replace semantics (not append) match {@see notifyUsing()} — repeated wiring
     * on the singleton would otherwise cause duplicate writes.
     */
    public function recordRunsTo(RunLog\RunRecorder ...$recorders): self
    {
        $this->runRecorders = array_values($recorders);

        return $this;
    }

    /**
     * Merge per-run context (cleared on {@see reset()}). Used by middleware to
     * stamp `url`/`method`/`status` onto the next finish.
     *
     * @param array<string, scalar|null> $context
     */
    public function withRunContext(array $context): self
    {
        $this->runContext = [...$this->runContext, ...$context];

        return $this;
    }

    /**
     * Append a persistent context provider — its return value is merged into the
     * resolved run context at {@see finish()} time (and, in debug mode, at the first
     * checkpoint for the stream's start record). Providers survive {@see reset()}
     * (they are wiring, not state) and are evaluated lazily, so they are not affected
     * by `start()`-then-`reset()` races.
     *
     * @param callable(self): array<string, scalar|null> $provider
     */
    public function pushRunContextProvider(callable $provider): self
    {
        $this->contextProviders[] = $provider;

        return $this;
    }

    /**
     * Resolve the merged run context: provider output first, per-run overrides on top.
     * A throwing provider is logged + skipped so a single broken provider cannot block
     * the rest of the recorder dispatch.
     *
     * @return array<string, scalar|null>
     */
    public function resolveRunContext(): array
    {
        $resolved = [];

        foreach ($this->contextProviders as $contextProvider) {
            try {
                $resolved = [...$resolved, ...$contextProvider($this)];
            } catch (\Throwable $e) {
                $this->logDispatchFailure('Stopwatch run context provider failed', $e);
            }
        }

        return [...$resolved, ...$this->runContext];
    }

    /**
     * Stash an object-bearing value for the current run that recorders can read but
     * which is *never* persisted via the standard scalar-only run-log frontmatter.
     * Typical use: a captured `Throwable` whose class/file/line/message the recorder
     * extracts and serialises in its own format.
     *
     * Cleared on {@see reset()} and at the end of {@see finish()} (same lifecycle as
     * per-run context). Keys are intended to be small constant strings such as
     * {@see self::TRANSIENT_EXCEPTION}.
     */
    public function withTransientContext(string $key, mixed $value): self
    {
        $this->transientContext[$key] = $value;

        return $this;
    }

    /**
     * Retrieve a transient context value set via {@see withTransientContext()}.
     * Returns `null` when the key is not present (no `KeyNotFound`-style exception).
     */
    public function transientContext(string $key): mixed
    {
        return $this->transientContext[$key] ?? null;
    }

    public function toLog(?string $title = null, ?string $level = null): self
    {
        $this->finish();

        $level ??= $this->logLevel ?? 'debug';

        if ($title !== null) {
            logger()->log($level, $title);
        }

        foreach ($this->checkpoints as $checkpoint) {
            logger()->log($level, $checkpoint->formattedPlainText(), $checkpoint->metadata ?? []);
        }

        logger()->log($level, "Total: {$this->totalRunDurationReadable()}");

        return $this;
    }

    public function toHtml(): string
    {
        $this->finish();

        return StopwatchHtmlRenderer::render(
            startLabel: e($this->startTime?->format('H:i:s.v') ?? ''),
            endLabel: e($this->endTime?->format('H:i:s.v') ?? ''),
            totalMs: $this->totalRunDuration()->totalMilliseconds,
            totalLabel: $this->totalRunDurationReadable(),
            checkpoints: $this->checkpoints,
            slowThresholdMs: $this->slowCheckpointThresholdMs,
            tail: '+' . $this->timeSinceLastCheckpointReadable() . ' after last checkpoint',
            markdown: $this->toMarkdown(),
            showLocations: $this->showLocations,
        );
    }

    /**
     * Markdown summary of the profile, suitable for pasting into an AI chat or a bug report:
     * a header block with totals + a per-checkpoint table.
     */
    public function toMarkdown(): string
    {
        $this->finish();

        $totals = $this->checkpoints->totals();

        return implode("\n", [
            ...$this->markdownSummary($totals),
            '',
            ...$this->markdownTable($totals),
        ]);
    }

    /**
     * @param array{queries: int, queryMs: float, memoryDelta: int, httpCount: int, httpMs: float, hasQueries: bool, hasMemory: bool, hasHttp: bool} $totals
     * @return list<string>
     */
    private function markdownSummary(array $totals): array
    {
        $lines = ['# Stopwatch profile', ''];
        $lines[] = '- **Total:** ' . $this->totalRunDurationReadable();
        $lines[] = '- **Checkpoints:** ' . $this->checkpoints->count();
        if ($this->startTime instanceof CarbonImmutable && $this->endTime instanceof CarbonImmutable) {
            $lines[] = '- **Window:** ' . $this->startTime->format('H:i:s.v') . ' → ' . $this->endTime->format('H:i:s.v');
        }

        $lines[] = '- **Slow threshold:** ' . $this->slowCheckpointThresholdMs . 'ms';
        if ($totals['hasQueries']) {
            $lines[] = '- **Queries (total):** ' . $totals['queries'] . ' in ' . self::formatDuration($totals['queryMs']);
        }

        if ($totals['hasHttp']) {
            $lines[] = '- **HTTP calls (total):** ' . $totals['httpCount'] . ' in ' . self::formatDuration($totals['httpMs']);
        }

        if ($totals['hasMemory']) {
            $lines[] = '- **Memory delta (total):** ' . StopwatchCheckpoint::formatMemoryDelta($totals['memoryDelta']);
        }

        return $lines;
    }

    /**
     * @param array{queries: int, queryMs: float, memoryDelta: int, httpCount: int, httpMs: float, hasQueries: bool, hasMemory: bool, hasHttp: bool} $totals
     * @return list<string>
     */
    private function markdownTable(array $totals): array
    {
        $totalMs = $this->totalRunDuration()->totalMilliseconds;
        $hasQ = $totals['hasQueries'];
        $hasM = $totals['hasMemory'];
        $hasH = $totals['hasHttp'];

        $headers = ['#', 'Checkpoint', 'Δ', 'Cumulative', 'Share', 'Slow'];
        if ($hasQ) {
            $headers[] = 'Queries';
        }

        if ($hasH) {
            $headers[] = 'HTTP';
        }

        if ($hasM) {
            $headers[] = 'Memory Δ';
        }

        if ($this->showLocations) {
            $headers[] = 'Location';
        }

        $headers[] = 'Metadata';

        $lines = [
            '| ' . implode(' | ', $headers) . ' |',
            '|' . str_repeat(' --- |', count($headers)),
        ];

        $idx = 0;
        foreach ($this->checkpoints as $checkpoint) {
            $idx++;
            $lines[] = '| ' . implode(' | ', $this->markdownRow($checkpoint, $idx, $totalMs, $hasQ, $hasM, $hasH)) . ' |';
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function markdownRow(StopwatchCheckpoint $cp, int $idx, float $totalMs, bool $hasQ, bool $hasM, bool $hasH): array
    {
        $delta = $cp->timeSinceLastCheckpoint->totalMilliseconds;
        $cum = (int) round($cp->timeSinceStopwatchStart->totalMilliseconds);
        $share = $totalMs > 0 ? round(($delta / $totalMs) * 100, 1) : 0;
        $row = [
            (string) $idx,
            $this->escapeMarkdownCell($cp->label),
            self::formatDuration($delta),
            self::formatDuration($cum),
            $share . '%',
            $delta >= $this->slowCheckpointThresholdMs
                ? round($delta / max(1, $this->slowCheckpointThresholdMs), 1) . '×'
                : '',
        ];
        if ($hasQ) {
            $row[] = $this->markdownQueryCell($cp);
        }

        if ($hasH) {
            $row[] = $this->markdownHttpCell($cp);
        }

        if ($hasM) {
            $row[] = $this->markdownMemoryCell($cp);
        }

        if ($this->showLocations) {
            $row[] = $this->escapeMarkdownCell($cp->location ?? '');
        }

        $row[] = $cp->metadata !== null
            ? $this->escapeMarkdownCell((string) json_encode($cp->metadata, StopwatchCheckpoint::SAFE_JSON_FLAGS))
            : '';

        return $row;
    }

    private function markdownQueryCell(StopwatchCheckpoint $cp): string
    {
        if ($cp->queryCount === null) {
            return '';
        }

        return $cp->queryCount . 'q in ' . self::formatDuration($cp->queryTimeMs ?? 0);
    }

    private function markdownHttpCell(StopwatchCheckpoint $cp): string
    {
        if ($cp->httpCount === null) {
            return '';
        }

        return $cp->httpCount . 'h in ' . self::formatDuration($cp->httpTimeMs ?? 0);
    }

    private function markdownMemoryCell(StopwatchCheckpoint $cp): string
    {
        if ($cp->memoryDelta === null) {
            return '';
        }

        return StopwatchCheckpoint::formatMemoryDelta($cp->memoryDelta);
    }

    private function escapeMarkdownCell(string $value): string
    {
        return str_replace(['|', "\n", "\r"], ['\\|', ' ', ''], $value);
    }

    public function toString(): string
    {
        return $this->totalRunDurationReadable();
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * @return array{
     *     startTime: non-falsy-string|null,
     *     endTime: non-falsy-string|null,
     *     checkpoints: array<array-key, CheckpointArray>,
     *     totalRunDuration: string,
     *     totalRunDurationMs: int,
     * }
     */
    public function toArray(): array
    {
        $this->finish();

        $totalMs = $this->totalRunDuration()->totalMilliseconds;

        return [
            'startTime' => $this->startTime?->format('H:i:s.u'),
            'endTime' => $this->endTime?->format('H:i:s.u'),
            'checkpoints' => array_map(static fn (StopwatchCheckpoint $checkpoint): array => $checkpoint->toArray(), $this->checkpoints->all()),
            'totalRunDuration' => round($totalMs, 1) . 'ms',
            'totalRunDurationMs' => (int) round($totalMs),
        ];
    }

    public function toJson(mixed $options = 0): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | $options);
    }

    public function toServerTiming(): string
    {
        $this->finish();

        $metrics = [];

        foreach ($this->checkpoints as $checkpoint) {
            $name = preg_replace('/[^a-zA-Z0-9_-]/', '-', $checkpoint->label) ?? $checkpoint->label;
            $dur = round($checkpoint->timeSinceLastCheckpoint->totalMilliseconds, 1);

            $desc = addcslashes($checkpoint->label, '"\\');
            $metrics[] = "{$name};dur={$dur};desc=\"{$desc}\"";
        }

        $totalMs = round($this->totalRunDuration()->totalMilliseconds, 1);
        $metrics[] = "total;dur={$totalMs};desc=\"Total\"";

        return implode(', ', $metrics);
    }
}
