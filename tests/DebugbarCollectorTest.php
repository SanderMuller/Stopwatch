<?php declare(strict_types=1);

namespace SanderMuller\Stopwatch\Tests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use SanderMuller\Stopwatch\Clock;
use SanderMuller\Stopwatch\FakeClock;
use SanderMuller\Stopwatch\Integrations\DebugbarCollector;
use SanderMuller\Stopwatch\Stopwatch;
use SanderMuller\Stopwatch\StopwatchCheckpoint;

final class DebugbarCollectorTest extends TestCase
{
    public function test_collect_returns_timeline_format(): void
    {
        $clock = new FakeClock();
        $stopwatch = Stopwatch::new(clock: $clock);
        $stopwatch->start();
        $clock->advance(10);
        $stopwatch->checkpoint('First');
        $clock->advance(30);
        $stopwatch->checkpoint('Second');

        $collector = new DebugbarCollector($stopwatch);
        $data = $collector->collect();

        self::assertArrayHasKey('start', $data);
        self::assertArrayHasKey('end', $data);
        self::assertArrayHasKey('duration', $data);
        self::assertArrayHasKey('duration_str', $data);
        self::assertArrayHasKey('measures', $data);

        self::assertSame('40ms', $data['duration_str']);
        self::assertSame(0.04, $data['duration']);
        self::assertCount(2, $data['measures']);
    }

    public function test_collect_measures_have_correct_timing(): void
    {
        $clock = new FakeClock();
        $stopwatch = Stopwatch::new(clock: $clock);
        $stopwatch->start();
        $clock->advance(10);
        $stopwatch->checkpoint('First');
        $clock->advance(30);
        $stopwatch->checkpoint('Second');

        $collector = new DebugbarCollector($stopwatch);
        $data = $collector->collect();

        $first = $data['measures'][0];
        self::assertSame('First', $first['label']);
        self::assertEquals(0, $first['relative_start']);
        self::assertSame(0.01, $first['relative_end']);
        self::assertSame(0.01, $first['duration']);
        self::assertSame('10ms', $first['duration_str']);

        $second = $data['measures'][1];
        self::assertSame('Second', $second['label']);
        self::assertSame(0.01, $second['relative_start']);
        self::assertSame(0.04, $second['relative_end']);
        self::assertSame(0.03, $second['duration']);
        self::assertSame('30ms', $second['duration_str']);
    }

    public function test_collect_keeps_sub_millisecond_durations(): void
    {
        $clock = new class implements Clock {
            public int $nanos = 0;

            public function hrtime(): int
            {
                return $this->nanos;
            }

            public function now(): CarbonImmutable
            {
                return CarbonImmutable::parse('2026-01-15 10:30:00');
            }
        };
        $stopwatch = Stopwatch::new(clock: $clock);
        $stopwatch->start();
        $clock->nanos = 400_000;
        $stopwatch->checkpoint('Quick');

        $data = (new DebugbarCollector($stopwatch))->collect();

        self::assertEqualsWithDelta(0.0004, $data['measures'][0]['duration'], 1e-9);
        self::assertEqualsWithDelta(0.0004, $data['measures'][0]['relative_end'], 1e-9);
        self::assertEqualsWithDelta(0.0004, $data['duration'], 1e-9);
    }

    public function test_collect_finishes_a_running_stopwatch(): void
    {
        $clock = new FakeClock();
        $stopwatch = Stopwatch::new(clock: $clock);
        $stopwatch->start();
        $stopwatch->checkpoint('Running');

        (new DebugbarCollector($stopwatch))->collect();

        self::assertTrue($stopwatch->ended());
    }

    public function test_collect_uses_stopwatch_start_time_for_anchoring(): void
    {
        $clock = new FakeClock();
        $stopwatch = Stopwatch::new(clock: $clock);
        $stopwatch->start();
        $clock->advance(10);
        $stopwatch->checkpoint('First');

        $collector = new DebugbarCollector($stopwatch);
        $data = $collector->collect();

        self::assertNotNull($stopwatch->startTime());
        $expectedStart = (float) $stopwatch->startTime()->format('U.u');
        self::assertSame($expectedStart, $data['start']);
        self::assertSame($expectedStart, $data['measures'][0]['start']);
    }

    public function test_collect_includes_query_metrics_in_params(): void
    {
        $clock = new FakeClock();
        $stopwatch = Stopwatch::new(clock: $clock);
        $stopwatch->start();
        $stopwatch->checkpoint('With queries', metadata: ['key' => 'val']);

        $collector = new DebugbarCollector($stopwatch);
        $data = $collector->collect();

        self::assertSame('val', $data['measures'][0]['params']['key']);
    }

    public function test_collect_puts_query_http_and_memory_totals_in_params(): void
    {
        Http::fake(['api.example.com/*' => Http::response('ok', 200)]);
        $stopwatch = stopwatch()->withQueryTracking()->withHttpTracking()->withMemoryTracking()->start();

        DB::select('SELECT 1');
        Http::get('https://api.example.com/users');
        $stopwatch->checkpoint('Tracked');

        $params = (new DebugbarCollector($stopwatch))->collect()['measures'][0]['params'];
        $checkpoint = $stopwatch->checkpoints()[0];

        self::assertSame("1q / {$checkpoint->queryTimeMs}ms", $params['queries']);
        self::assertSame("1h / {$checkpoint->httpTimeMs}ms", $params['http']);
        self::assertSame(StopwatchCheckpoint::formatMemoryDelta((int) $checkpoint->memoryDelta), $params['memory']);
    }

    public function test_collect_handles_empty_stopwatch(): void
    {
        $stopwatch = Stopwatch::new(clock: new FakeClock());

        $collector = new DebugbarCollector($stopwatch);
        $data = $collector->collect();

        self::assertSame([], $data['measures']);
        self::assertSame('0ms', $data['duration_str']);
    }

    public function test_get_name_returns_stopwatch(): void
    {
        $collector = new DebugbarCollector(Stopwatch::new());

        self::assertSame('stopwatch', $collector->getName());
    }

    public function test_get_widgets_returns_timeline_and_badge(): void
    {
        $collector = new DebugbarCollector(Stopwatch::new());
        $widgets = $collector->getWidgets();

        self::assertArrayHasKey('stopwatch', $widgets);
        self::assertArrayHasKey('widget', $widgets['stopwatch']);
        self::assertSame('PhpDebugBar.Widgets.TimelineWidget', $widgets['stopwatch']['widget']);

        self::assertArrayHasKey('stopwatch:badge', $widgets);
        self::assertArrayHasKey('map', $widgets['stopwatch:badge']);
        self::assertSame('stopwatch.duration_str', $widgets['stopwatch:badge']['map']);
    }
}
