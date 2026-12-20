<?php

namespace Daywatch;

use Daywatch\Commands\WatchTestCommand;
use Daywatch\Listeners\CapturesCommands;
use Daywatch\Listeners\CapturesExceptions;
use Daywatch\Listeners\CapturesJobs;
use Daywatch\Listeners\CapturesRequests;
use Daywatch\Listeners\CapturesScheduledTasks;
use Illuminate\Support\ServiceProvider;

class WatchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/watch.php', 'watch');

        $this->app->singleton(Recorder::class, fn ($app) => new Recorder($app['config']->get('watch', [])));
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/watch.php' => config_path('watch.php')], 'watch-config');

        $recorder = $this->app->make(Recorder::class);

        if ($this->app->runningInConsole()) {
            $this->commands([WatchTestCommand::class]);
        }

        if (! $recorder->enabled()) {
            return;
        }

        (new CapturesRequests($recorder, $this->app['config']->get('watch', [])))->listen($this->app['events']);
        (new CapturesExceptions($recorder))->listen($this->app['events']);
        (new CapturesJobs($recorder))->listen($this->app['events']);
        (new CapturesScheduledTasks($recorder))->listen($this->app['events']);
        (new CapturesCommands($recorder, $this->app['config']->get('watch.ignore_commands', [])))->listen($this->app['events']);

        // After the response is sent (PHP-FPM) or when the process ends, send what was collected.
        $this->app->terminating(fn () => $recorder->flush());
    }
}
