<?php declare(strict_types=1);

namespace SanderMuller\Stopwatch\Tests\Support;

use SanderMuller\Stopwatch\RunLog\RunRecorder;
use SanderMuller\Stopwatch\Stopwatch;

final class CapturingRunRecorder implements RunRecorder
{
    /** @var array<string, scalar|null>|null */
    public ?array $context = null;

    public function record(Stopwatch $stopwatch, array $context): void
    {
        $this->context = $context;
    }
}
