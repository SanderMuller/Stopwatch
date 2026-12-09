<?php declare(strict_types=1);

namespace SanderMuller\Stopwatch\Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Testing\PendingCommand;
use LogicException;
use Orchestra\Testbench\TestCase as Orchestra;
use SanderMuller\Stopwatch\ServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ServiceProvider::class];
    }

    protected function app(): Application
    {
        if (! $this->app instanceof Application) {
            throw new LogicException('The application is not booted.');
        }

        return $this->app;
    }

    /**
     * Laravel reroutes the Symfony console events to CommandStarting and
     * CommandFinished in a booted() callback that skips unit tests
     * (Foundation\Console\Kernel::__construct). The app is already booted here,
     * so the callback runs at once while 'env' is briefly not 'testing'.
     */
    protected function consoleKernelWithCommandEvents(): ConsoleKernel
    {
        $app = $this->app();
        $app->forgetInstance(Kernel::class);
        Artisan::clearResolvedInstance(Kernel::class);

        $environment = $app->environment();
        $app->instance('env', 'local');

        try {
            $kernel = $app->make(Kernel::class);
        } finally {
            $app->instance('env', $environment);
        }

        if (! $kernel instanceof ConsoleKernel) {
            throw new LogicException('The console kernel is not a Foundation console kernel.');
        }

        return $kernel;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function command(string $command, array $parameters = []): PendingCommand
    {
        $pendingCommand = $this->artisan($command, $parameters);

        if (! $pendingCommand instanceof PendingCommand) {
            throw new LogicException('Console output mocking is off, so artisan() returned an exit code.');
        }

        return $pendingCommand;
    }
}
